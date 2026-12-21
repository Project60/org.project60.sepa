<?php
/*-------------------------------------------------------+
| Project 60 - SEPA direct debit                         |
| Copyright (C) 2013-2018 TTTP                           |
| Author: X+                                             |
+--------------------------------------------------------+
| This program is released as free software under the    |
| Affero GPL license. You can redistribute it and/or     |
| modify it under the terms of this license which you    |
| can read by viewing the included agpl.txt or online    |
| at www.gnu.org/licenses/agpl.html. Removal of this     |
| copyright header is strictly prohibited without        |
| written permission from the original author(s).        |
+--------------------------------------------------------*/

declare(strict_types = 1);

/**
 * File for the CiviCRM sepa_mandate business logic
 *
 * @package CiviCRM_SEPA
 *
 */

use Civi\Api4\SepaCreditor;
use Civi\Api4\SepaMandate;
use Civi\Core\Event\PreEvent;
use Civi\Core\HookInterface;
use Civi\Sepa\Lock\SepaBatchLockManager;
use CRM_Sepa_ExtensionUtil as E;
use Webmozart\Assert\Assert;

/**
 * Class contains functions for Sepa mandates
 */
class CRM_Sepa_BAO_SEPAMandate extends CRM_Sepa_DAO_SEPAMandate implements HookInterface {

  /**
   * @throws \CRM_Core_Exception
   */
  // phpcs:ignore Generic.Metrics.CyclomaticComplexity.MaxExceeded
  public static function self_hook_civicrm_pre(PreEvent $event): void {
    if (!in_array($event->action, ['create', 'edit'], TRUE)) {
      return;
    }

    /**
     * @var array{
     *   id?: int|numeric-string,
     *   creditor_id?: int|numeric-string,
     *   date?: string,
     *   reference?: string,
     *   type?: string,
     *   iban?: string,
     *   bic?: string,
     *   ...
     * } $params
     */
    $params = &$event->params;

    // load the creditor
    if (empty($params['creditor_id'])) {
      if ('create' === $event->action) {
        // new mandate, use the default creditor
        $default_creditor = CRM_Sepa_Logic_Settings::defaultCreditor();
        if (NULL === $default_creditor) {
          throw new \RuntimeException('Default creditor is missing');
        }

        $params['creditor_id'] = (int) $default_creditor->id;
      }
      else {
        // existing mandate, get creditor
        Assert::keyExists($params, 'id');
        $params['creditor_id'] = SepaMandate::get(FALSE)
          ->addSelect('creditor_id')
          ->addWhere('id', '=', $params['id'])
          ->execute()
          ->single()['creditor_id'];
      }
    }
    /** @var array{mandate_prefix: string|null, creditor_type: string|null} $creditor */
    $creditor = SepaCreditor::get(FALSE)
      ->setSelect(['mandate_prefix', 'creditor_type'])
      ->addWhere('id', '=', $params['creditor_id'])
      ->execute()
      ->single();

    if ('create' === $event->action) {
      // we are creating a NEW MANDATE...

      // call the hook
      CRM_Utils_SepaCustomisationHooks::create_mandate($params);

      // set a default (signature) date
      if (empty($params['date'])) {
        $params['date'] = date('YmdHis');
      }

      // make sure it has a reference
      if (empty($params['reference'])) {
        // If no mandate reference was supplied by the caller nor the customisation hook, create a nice default one.
        $uuid = CRM_Core_DAO::singleValueQuery('SELECT CONV(UUID_SHORT(), 10, 36)');
        $params['reference'] =
          $creditor['mandate_prefix'] . '-' . $params['creditor_id'] . '-' .
          $params['type'] . '-' . date('Y') . '-' . $uuid;
      }
    }

    // validate IBAN / BIC / reference
    if (!empty($params['iban'])) {
      $params['iban'] = CRM_Sepa_Logic_Verification::formatIBAN($params['iban'], $creditor['creditor_type'] ?? 'SEPA');
      $iban_error = CRM_Sepa_Logic_Verification::verifyIBAN($params['iban'], $creditor['creditor_type'] ?? 'SEPA');
      if ($iban_error) {
        throw new CRM_Core_Exception($iban_error . ': ' . $params['iban']);
      }
    }

    if (!empty($params['bic'])) {
      $params['bic'] = CRM_Sepa_Logic_Verification::formatBIC($params['bic'], $creditor['creditor_type'] ?? 'SEPA');
      $bic_error = CRM_Sepa_Logic_Verification::verifyBIC($params['bic'], $creditor['creditor_type'] ?? 'SEPA');
      if ($bic_error) {
        throw new CRM_Core_Exception($bic_error . ':' . $params['bic']);
      }
    }

    if (isset($params['reference']) && strlen($params['reference']) > 0) {
      $reference_error = CRM_Sepa_Logic_Verification::verifyReference(
        $params['reference'],
        $creditor['creditor_type'] ?? 'SEPA'
      );
      if ($reference_error) {
        throw new CRM_Core_Exception($reference_error . ':' . $params['reference']);
      }
    }

    if (!isset($params['validation_date'])) {
      $status = $params['status'] ?? NULL;
      if (NULL === $status && 'edit' === $event->action) {
        $status = SepaMandate::get(FALSE)->addSelect('status')->addWhere(
            'id', '=', $params['id']
          )->execute()->single()['status'];
      }

      if (self::is_active($status)) {
        $params['validation_date'] = date('YmdHis');
      }
    }
  }

  public static function is_active(string $mandateStatus): bool {
    switch ($mandateStatus) {
      case 'INIT':
      case 'ONHOLD':
      case 'CANCELLED':
      case 'INVALID':
        return FALSE;

      default:
        return TRUE;
    }
  }

  /**
   * getContract() returns the contribution or recurring contribution this mandate uses as a contract
   */
  private function getContract(): CRM_Contribute_BAO_ContributionRecur|CRM_Contribute_BAO_Contribution|null {
    $etp = $this->entity_table;
    $eid = $this->entity_id;
    switch ($etp) {
      case 'civicrm_contribution_recur':
        $recur = new CRM_Contribute_BAO_ContributionRecur();
        $recur->get('id', (string) $eid);
        return $recur;

      case 'civicrm_contribution':
        $contr = new CRM_Contribute_BAO_Contribution();
        $contr->get('id', (string) $eid);
        return $contr;

      default:
        echo 'Huh ? ' . $etp;
    }
    return NULL;
  }

  /**
   * findContribution() locates a contribution created within the scope of the contract.
   *   MANDATE -> CONTRIBUTION_RECUR -> CONTRIBUTION
   * or
   *   MANDATE -> CONTRIBUTION
   */
  public function findContribution(): ?CRM_Contribute_BAO_Contribution {
    $etp = $this->entity_table;
    $eid = $this->entity_id;
    switch ($etp) {
      case 'civicrm_contribution_recur':
        $contr = new CRM_Contribute_BAO_Contribution();
        $contr->get('contribution_recur_id', (string) $eid);
        return $contr;

      case 'civicrm_contribution':
        $contr = new CRM_Contribute_BAO_Contribution();
        $contr->get('id', (string) $eid);
        return $contr;

      default:
        echo 'Huh ? ' . $etp;
    }
    return NULL;
  }

  /**
   * Looks like an unused function, candidate for deprecation because of nasty code
   *
   * @deprecated
   * @return array
   */
  public function getUnbatchedContributionIds(): array {
    // 1.determine the contract (ie. find out how to get contributions)
    $contrib = $this->getContract();

    // 2. if it is a recurring one, get the contribs that match the pattern
    if ($contrib instanceof CRM_Contribute_BAO_ContributionRecur) {
      $query = "
        SELECT c.id AS id, b.id  AS batch_id
        FROM civicrm_contribution c
        LEFT JOIN civicrm_entity_batch eb ON c.id = eb.entity_id AND eb.entity_table = 'civicrm_contribution'
        LEFT JOIN civicrm_batch b ON b.id = eb.batch_id
        WHERE c.contribution_recur_id = " . $contrib->id . '
        AND b.type_id IN ( ' . 222 . ' )
        HAVING batch_id IS NULL';
      /** @var \CRM_Core_DAO $dao */
      $dao = CRM_Core_DAO::executeQuery($query);
      $contributions = [];
      while ($dao->fetch()) {
        $contributions[] = $dao->id;
      }
      return $contributions;
    }

    if ($contrib instanceof CRM_Contribute_BAO_Contribution) {
      return [$contrib->id];
    }

    return [];
  }

  /**
   * Gets the mandate for any  given contribution
   *
   * @param int|string $contribution_id
   *   ID of the contribution
   *
   * @return array|null
   *   basic mandate data like id, type, creditor_id, etc.
   */
  public static function getMandateFor(int|string $contribution_id): ?array {
    $contribution_id = (int) $contribution_id;
    // cache results
    static $contribution_map = [];
    if (array_key_exists($contribution_id, $contribution_map)) {
      return $contribution_map[$contribution_id];
    }

    // run the lookup
    /** @var \CRM_Core_DAO $mandate_query */
    $mandate_query = CRM_Core_DAO::executeQuery("
    SELECT
      COALESCE(ooff_mandate.id, rcur_mandate.id)                   AS mandate_id,
      COALESCE(ooff_mandate.type, rcur_mandate.type)               AS type,
      COALESCE(ooff_mandate.status, rcur_mandate.status)           AS status,
      COALESCE(ooff_mandate.creditor_id, rcur_mandate.creditor_id) AS creditor_id,
      COALESCE(ooff_mandate.reference, rcur_mandate.reference)     AS reference,
      COALESCE(ooff_mandate.contact_id, rcur_mandate.contact_id)   AS contact_id,
      COALESCE(ooff_mandate.iban, rcur_mandate.iban)               AS iban,
      COALESCE(ooff_mandate.bic, rcur_mandate.bic)                 AS bic
    FROM civicrm_contribution contribution
    LEFT JOIN civicrm_sdd_mandate ooff_mandate
           ON ooff_mandate.entity_id = contribution.id
           AND ooff_mandate.entity_table = 'civicrm_contribution'
    LEFT JOIN civicrm_sdd_mandate rcur_mandate
           ON rcur_mandate.entity_id = contribution.contribution_recur_id
           AND rcur_mandate.entity_table = 'civicrm_contribution_recur'
    WHERE contribution.id = {$contribution_id}
    LIMIT 1");
    if ($mandate_query->fetch() && !empty($mandate_query->mandate_id)) {
      $contribution_map[$contribution_id] = [
        'id'          => $mandate_query->mandate_id,
        'type'        => $mandate_query->type,
        'status'      => $mandate_query->status,
        'creditor_id' => $mandate_query->creditor_id,
        'reference'   => $mandate_query->reference,
        'contact_id'  => $mandate_query->contact_id,
        'iban'        => $mandate_query->iban,
        'bic'         => $mandate_query->bic,
      ];
    }
    else {
      $contribution_map[$contribution_id] = NULL;
    }
    return $contribution_map[$contribution_id];
  }

  /**
   * gracefully terminates OOFF mandates
   *
   * @param int|string $mandate_id mandate ID
   * @param string $new_end_date_str requested end_date
   * @param string|null $cancel_reason cancel reason to set
   * @param array|null $mandate
   *
   * @return bool success
   * @author endres -at- systopia.de
   */
  public static function terminateOOFFMandate(
    int|string $mandate_id,
    string $new_end_date_str,
    ?string $cancel_reason = NULL,
    ?array $mandate = NULL
  ): bool {
    $mandate_id = (int) $mandate_id;
    // use a lock, in case somebody is batching just now
    $lock = SepaBatchLockManager::getInstance()->getLock();
    if (!$lock->acquire()) {
      CRM_Core_Session::setStatus(
        sprintf(E::ts('Cannot close mandate [%s], batching in progress!'), $mandate_id),
        E::ts('Error'),
        'error'
      );
      return FALSE;
    }

    // if not passed by param, load the mandate
    if ($mandate == NULL || $mandate_id != $mandate['id']) {
      $mandate = civicrm_api3('SepaMandate', 'getsingle', ['id' => $mandate_id]);
      if (isset($mandate['is_error'])) {
        CRM_Core_Session::setStatus(
          sprintf(E::ts("Cannot read mandate [%s]. Error was: '%s'"), $mandate_id, $mandate['error_message']),
          E::ts('Error'),
          'error'
        );
        return FALSE;
      }
    }

    // check if it's really a OOFF mandate
    if ($mandate['type'] != 'OOFF') {
      Civi::log()->debug('org.project60.sepa: the terminateOOFFMandate method can only modify OOFF mandates!');
      return FALSE;
    }

    // check if it's not been SENT yet
    if ($mandate['status'] != 'OOFF' && $mandate['status'] != 'INIT') {
      Civi::log()->debug('org.project60.sepa: the terminateOOFFMandate method can only modify OOFF mandates!');
      return FALSE;
    }

    // check if it's not in a closed group (should not be possible, but just to be sure...)
    $contribution_id = $mandate['entity_id'];
    $group_status_id_open = (int) CRM_Core_PseudoConstant::getKey('CRM_Batch_BAO_Batch', 'status_id', 'Open');
    $is_in_closed_group = CRM_Core_DAO::singleValueQuery("
      SELECT COUNT(civicrm_sdd_contribution_txgroup.id)
      FROM civicrm_sdd_contribution_txgroup
      LEFT JOIN civicrm_sdd_txgroup ON civicrm_sdd_contribution_txgroup.txgroup_id = civicrm_sdd_txgroup.id
      WHERE contribution_id = $contribution_id
      AND status_id <> $group_status_id_open;");
    if ($is_in_closed_group) {
      CRM_Core_Session::setStatus(
        sprintf(E::ts("Cannot close mandate [%s], it's alread batched in a non-open group!"), $mandate_id),
        E::ts('Error'),
        'error'
      );
      return FALSE;
    }

    // NOW: cancel this mandate
    // first: cancel the mandate entity
    $result = civicrm_api3('SepaMandate', 'create', [
      'id'        => $mandate_id,
      'status'    => 'INVALID',
    ]);
    if (!empty($result['is_error'])) {
      CRM_Core_Session::setStatus(
        sprintf(E::ts("Cannot properly end mandate [%s]. Error was: '%s'"), $mandate_id, $result['error_message']),
        E::ts('Error'),
        'warn'
      );
    }

    // then: cancel the associated contribution
    $contribution_id_cancelled = (int) CRM_Core_PseudoConstant::getKey(
      'CRM_Contribute_BAO_Contribution',
      'contribution_status_id',
      'Cancelled'
    );
    $result = civicrm_api3('Contribution', 'create', [
      'id'                        => $contribution_id,
      'contribution_status_id'    => $contribution_id_cancelled,
      'cancel_reason'             => $cancel_reason,
      'cancel_date'               => date('YmdHis', strtotime($new_end_date_str)),
    ]);
    if (!empty($result['is_error'])) {
      CRM_Core_Session::setStatus(
        sprintf(E::ts("Cannot properly end mandate [%s]. Error was: '%s'"), $mandate_id, $result['error_message']),
        E::ts('Error'),
        'warn'
      );
    }

    // finally: remove contribution from any open SEPA groups
    CRM_Core_DAO::executeQuery(
      "DELETE FROM civicrm_sdd_contribution_txgroup WHERE contribution_id = $contribution_id;"
    );

    return TRUE;
  }

  /**
   * gracefully terminates RCUR mandates
   *
   * @param int|string $mandate_id mandate ID
   * @param string $new_end_date_str requested end_date
   * @param string|null $cancel_reason cancel reason to set
   * @param bool $error_to_ui
   *   if TRUE will write errors to Session::status and return FALSE else will
   *   throw errors
   *
   * @return bool success
   */
  // phpcs:ignore Generic.Metrics.CyclomaticComplexity.MaxExceeded
  public static function terminateMandate(
    int|string $mandate_id,
    string $new_end_date_str,
    ?string $cancel_reason = NULL,
    bool $error_to_ui = TRUE
  ) {
    $mandate_id = (int) $mandate_id;
    $contribution_id_pending = CRM_Core_PseudoConstant::getKey(
      'CRM_Contribute_BAO_Contribution',
      'contribution_status_id',
      'Pending'
    );
    // use a lock, in case somebody is batching just now
    $lock = SepaBatchLockManager::getInstance()->getLock();
    if (!$lock->acquire()) {
      $error_message = sprintf(E::ts('Cannot terminate mandate [%s], batching in progress!'), $mandate_id);
      if ($error_to_ui) {
        CRM_Core_Session::setStatus($error_message, E::ts('Error'), 'error');
        return FALSE;
      }
      else {
        throw new Exception($error_message);
      }
    }

    // first, load the mandate
    try {
      $mandate = SepaMandate::get(FALSE)
        ->addWhere('id', '=', $mandate_id)
        ->execute()
        ->single();
    }
    catch (\CRM_Core_Exception $e) {
      $error_message = E::ts(
        "Cannot read mandate [%1]. Error was: '%2'",
        [
          1 => $mandate_id,
          2 => $e->getMessage(),
        ]
      );
      if ($error_to_ui) {
        CRM_Core_Session::setStatus($error_message, E::ts('Error'), 'error');
        return FALSE;
      }
      else {
        throw new CRM_Core_Exception($error_message, $e->getErrorCode(), $e->getErrorData(), $e);
      }
    }

    // check the mandate type
    if ($mandate['type'] == 'OOFF') {
      return CRM_Sepa_BAO_SEPAMandate::terminateOOFFMandate($mandate_id, $new_end_date_str, $cancel_reason, $mandate);

    }
    elseif ($mandate['type'] != 'RCUR') {
      $error_message = E::ts('You can only modify the end date of recurring contribution mandates.');
      if ($error_to_ui) {
        CRM_Core_Session::setStatus($error_message, E::ts('Error'), 'error');
        return FALSE;
      }
      else {
        throw new Exception($error_message);
      }
    }

    // load the contribution
    $contribution_id = $mandate['entity_id'];
    $contribution = civicrm_api3('ContributionRecur', 'getsingle', ['id' => $contribution_id]);
    if (isset($contribution['is_error']) && $contribution['is_error']) {
      $error_message = sprintf(
        E::ts("Cannot read contribution [%s]. Error was: '%s'"),
        $contribution_id,
        $contribution['error_message']
      );
      if ($error_to_ui) {
        CRM_Core_Session::setStatus($error_message, E::ts('Error'), 'error');
        return FALSE;
      }
      else {
        throw new Exception($error_message);
      }
    }

    // check the date
    $today = strtotime(CRM_Utils_Time::date('Y-m-d'));
    $new_end_date = strtotime($new_end_date_str);
    Assert::integer($new_end_date);

    if ($new_end_date < $today) {
      $error_message = E::ts('You cannot set an end date in the past.');
      if ($error_to_ui) {
        CRM_Core_Session::setStatus($error_message, E::ts('Error'), 'error');
        return FALSE;
      }
      else {
        throw new CRM_Core_Exception($error_message);
      }
    }

    // actually set the date
    $query = [
      'id'        => $contribution_id,
      'currency'  => $contribution['currency'],
      'end_date'  => date('YmdHis', $new_end_date),
    ];
    if ($cancel_reason) {
      // FIXME: cancel_reason does not exist in contribution_recur!!
      //$query['cancel_reason'] = $cancel_reason;
      $query['cancel_date'] = $query['end_date'];
    }

    $result = civicrm_api3('ContributionRecur', 'create', $query);
    if (isset($result['is_error']) && $result['is_error']) {
      $error_message = sprintf(
        E::ts("Cannot modify recurring contribution [%s]. Error was: '%s'"),
        $contribution_id,
        $result['error_message']
      );
      if ($error_to_ui) {
        CRM_Core_Session::setStatus($error_message, E::ts('Error'), 'error');
        return FALSE;
      }
      else {
        throw new Exception($error_message);
      }
    }

    // set the cancel reason
    if ($cancel_reason) {
      // ..and create a note, since the contribution_recur does not have cancel_reason

      // FIXME: this is a workaround due to CRM-14901,
      //   see https://github.com/Project60/org.project60.sepa/issues/401
      $create_note_query = "
      INSERT INTO civicrm_note (entity_table, entity_id, modified_date, subject, note, privacy)
             VALUES('civicrm_contribution_recur', %1, %2, 'cancel_reason', %3, 0)";
      $create_note_parameters = [
        1 => [$contribution_id, 'Integer'],
        2 => [date('YmdHis'), 'String'],
        3 => [$cancel_reason, 'String'],
      ];
      CRM_Core_DAO::executeQuery($create_note_query, $create_note_parameters);
    }

    // find already created contributions that are now obsolete...
    $obsolete_ids = [];
    $deleted_ids = [];
    $newEndDate = date('Y-m-d', $new_end_date);
    $obsolete_query = "
    SELECT id
    FROM civicrm_contribution
    WHERE receive_date > '$newEndDate'
      AND contribution_recur_id = $contribution_id
      AND contribution_status_id = $contribution_id_pending;";
    /** @var \CRM_Core_DAO $obsolete_ids_query */
    $obsolete_ids_query = CRM_Core_DAO::executeQuery($obsolete_query);
    while ($obsolete_ids_query->fetch()) {
      array_push($obsolete_ids, $obsolete_ids_query->id);
    }

    // ...and delete them:
    foreach ($obsolete_ids as $obsolete_id) {
      $delete_result = civicrm_api3('Contribution', 'delete', ['id' => $obsolete_id]);
      if (isset($delete_result['is_error']) && $delete_result['is_error']) {
        CRM_Core_Session::setStatus(
          sprintf(
            E::ts("Cannot delete scheduled contribution [%s]. Error was: '%s'"),
            $obsolete_id,
            $delete_result['error_message']
          ),
          E::ts('Error'),
          'warn'
        );
      }
      else {
        array_push($deleted_ids, $obsolete_id);
      }
    }
    if (count($deleted_ids)) {
      // also, remove them from the groups
      $deleted_ids_string = implode(',', $deleted_ids);
      CRM_Core_DAO::executeQuery(
        "DELETE FROM civicrm_sdd_contribution_txgroup WHERE contribution_id IN ($deleted_ids_string);"
      );
    }

    // finally, let the API close the mandate if end_date is now
    if ($new_end_date <= $today) {
      $close_result = civicrm_api3('SepaAlternativeBatching', 'closeended');
      if (isset($close_result['is_error']) && $close_result['is_error']) {
        if ($error_to_ui) {
          CRM_Core_Session::setStatus(
            sprintf(E::ts("Closing Mandate failed. Error was: '%s'"), $close_result['error_message']),
            E::ts('Error'),
            'warn'
          );
        }
      }
    }

    if ($error_to_ui) {
      CRM_Core_Session::setStatus(E::ts('New end date set.'), E::ts('Mandate updated.'), 'info');
      CRM_Core_Session::setStatus(
        // phpcs:ignore Generic.Files.LineLength.TooLong
        E::ts('Please note, that any <i>closed</i> batches that include this mandate cannot be changed any more - all pending contributions will still be executed.'),
        E::ts('Mandate updated.'),
        'warn'
      );

      if (count($deleted_ids)) {
        CRM_Core_Session::setStatus(
          sprintf(E::ts('Successfully deleted %d now obsolete contributions.'), count($deleted_ids)),
          E::ts('Mandate updated.'),
          'info'
        );
      }
    }

    return TRUE;
  }

  /**
   * Allows you to modifiy certain mandate parameters of an active mandate:
   *  - amount
   *  - campaign_id
   *  - financial type
   *  - cycle_day
   *
   * Changes will take effect out to all future contributions,
   *  including already created ones in status 'Pending'
   *
   * @param int|string $mandate_id
   * @param array<string, mixed> $changes
   *
   * @return list<string>
   *
   * @throws Exception
   */
  // phpcs:ignore Generic.Metrics.CyclomaticComplexity.TooHigh
  public static function modifyMandate(int|string $mandate_id, array $changes): array {
    $mandate_id = (int) $mandate_id;
    // use a lock, in case somebody is batching just now
    $lock = SepaBatchLockManager::getInstance()->getLock();
    if (!$lock->acquire()) {
      throw new Exception(E::ts('Cannot adjust mandate [%1], batching in progress!', [1 => $mandate_id]));
    }

    // load the mandate
    $mandate = SepaMandate::get(TRUE)
      ->addWhere('id', '=', $mandate_id)
      ->execute()
      ->single();
    if ($mandate['type'] != 'RCUR') {
      throw new Exception(E::ts('You can only modify RCUR mandates.'));
    }
    /** @var array<string, mixed> $contribution_rcur */
    $contribution_rcur = civicrm_api3('ContributionRecur', 'getsingle', ['id' => $mandate['entity_id']]);

    // collect the changes
    $changes_subjects = [];
    $changes_details = [];

    // BANK DETAIL CHANGES (applies to the MANDATE ENTITY)
    $bank_data_changes = [];
    if (!empty($changes['account_holder']) && $changes['account_holder'] != $mandate['account_holder']) {
      $bank_data_changes['account_holder'] = $changes['account_holder'];
      $changes_details[] = E::ts(
        "Account Holder changed from '%1' to '%2'",
        [1 => $mandate['account_holder'], 2 => $changes['account_holder']]
      );
    }
    if (!empty($changes['iban']) && $changes['iban'] != $mandate['iban']) {
      $bank_data_changes['iban'] = $changes['iban'];
      $changes_details[] = E::ts(
        "IBAN changed from '%1' to '%2'",
        [1 => $mandate['iban'], 2 => $changes['iban']]
      );
    }
    if (!empty($changes['bic']) && $changes['bic'] != $mandate['bic']) {
      $bank_data_changes['bic'] = $changes['bic'];
      $changes_details[] = E::ts(
        "BIC changed from '%1' to '%2'",
        [1 => $mandate['bic'], 2 => $changes['bic']]
      );
    }
    if (!empty($bank_data_changes)) {
      $bank_data_changes['id'] = $mandate['id'];
      $changes_subjects[] = E::ts('Bank details changed');
      civicrm_api3('SepaMandate', 'create', $bank_data_changes);
    }

    // AMOUNT CHANGE (applied to the CONTRIBUTION)
    $contribution_changes = [];
    if (!empty($changes['amount']) && $changes['amount'] != $contribution_rcur['amount']) {
      if ($changes['amount'] <= 0) {
        throw new Exception(E::ts('The amount has to be positive.'));
      }

      // record the change
      $contribution_changes['amount'] = $changes['amount'];
      $change_variables = [
        1 => CRM_Utils_Money::format((float) $contribution_rcur['amount'], $contribution_rcur['currency']),
        2 => CRM_Utils_Money::format((float) $changes['amount'], $contribution_rcur['currency']),
      ];
      if ($changes['amount'] > $contribution_rcur['amount']) {
        $changes_subjects[] = E::ts('Amount increased');
        $changes_details[] = E::ts('Amount increased from %1 to %2', $change_variables);
      }
      else {
        $changes_subjects[] = E::ts('Amount decreased', $change_variables);
        $changes_details[] = E::ts('Amount decreased from %1 to %2', $change_variables);
      }
    }

    // FINANCIAL TYPE CHANGE
    if (
      !empty($changes['financial_type_id'])
      && $changes['financial_type_id'] != $contribution_rcur['financial_type_id']
    ) {
      /** @var list<array{id: int, label: string, name: string}> $financialTypeOptions */
      $financialTypeOptions = Civi::entity('Contribution')->getOptions('financial_type_id');
      $financial_types = array_column($financialTypeOptions, 'label', 'id');
      if (empty($financial_types[$changes['financial_type_id']])) {
        throw new Exception(E::ts('Invalid financial type ID [%1] supplied.', [1 => $changes['financial_type_id']]));
      }
      $contribution_changes['financial_type_id'] = $changes['financial_type_id'];
      $changes_subjects[] = E::ts('Financial type changed');
      $changes_details[] = E::ts(
          "Financial type changed from '%1' to '%2'.",
        [
          1 => $financial_types[$contribution_rcur['financial_type_id']],
          2 => $financial_types[$changes['financial_type_id']],
        ]
      );
    }

    // CAMPAIGN CHANGE
    if (!empty($changes['campaign_id']) && $changes['campaign_id'] != $contribution_rcur['campaign_id']) {
      $contribution_changes['campaign_id'] = $changes['campaign_id'];
      $old_campaign = civicrm_api3('Campaign', 'getsingle', ['id' => $contribution_rcur['campaign_id']]);
      $new_campaign = civicrm_api3('Campaign', 'getsingle', ['id' => $changes['campaign_id']]);
      $changes_subjects[] = E::ts('Campaign changed');
      $changes_details[] = E::ts(
        "Campaign changed from '%1' [%2] to '%3' [%4].",
        [
          1 => $old_campaign['title'],
          2 => $contribution_rcur['campaign_id'],
          3 => $new_campaign['title'],
          4 => $changes['campaign_id'],
        ]
      );
    }

    // CYCLE DAY CHANGE
    if (!empty($changes['cycle_day']) && $changes['cycle_day'] != $contribution_rcur['cycle_day']) {
      $contribution_changes['cycle_day'] = $changes['cycle_day'];
      $changes_subjects[] = E::ts('Cycle day changed');
      $changes_details[] = E::ts(
        "Cycle day changed from '%1' to '%2'.",
        [
          1 => $contribution_rcur['cycle_day'],
          2 => $changes['cycle_day'],
        ]
      );
    }

    if (!empty($contribution_changes)) {
      // change the recurring contribution
      $contribution_changes['id'] = $contribution_rcur['id'];
      $contribution_changes['currency'] = $contribution_rcur['currency'];
      civicrm_api3('ContributionRecur', 'create', $contribution_changes);

      // ...AND pending associated contributions
      $contributions2update = civicrm_api3('Contribution', 'get', [
        'receive_date'           => ['>=' => date('YmdHis')],
        'contribution_recur_id'  => $contribution_rcur['id'],
        'contribution_status_id' => CRM_Core_PseudoConstant::getKey(
          'CRM_Contribute_BAO_Contribution',
          'contribution_status_id',
          'Pending'
        ),
        'return'                 => 'id',
        'option.limit'           => 0,
      ]);

      // save details
      $changes_details[] = E::ts(
        '%1 pending contributions were adjusted as well.',
        [1 => $contributions2update['count']]
      );

      // amount is 'total_amount' for contributions
      if (isset($contribution_changes['amount'])) {
        $contribution_changes['total_amount'] = $contribution_changes['amount'];
        unset($contribution_changes['amount']);
      }

      // now update all pending contributions
      foreach ($contributions2update['values'] as $contribution) {
        $contribution_changes['id'] = $contribution['id'];
        civicrm_api3('Contribution', 'create', $contribution_changes);
      }
    }

    // finally: generate acitivity
    if (!empty($changes_details)) {
      if (count($changes_subjects) == 1) {
        self::generateModificationActivity($mandate, $changes_subjects[0], $changes_details);
      }
      else {
        $subject = E::ts('Multiple changes');
        self::generateModificationActivity($mandate, $subject, $changes_details);
      }
    }

    return $changes_details;
  }

  /**
   * Generate a new activity
   */
  public static function generateModificationActivity(array $mandate, string $subject, array $detail_lines): void {
    // get / create activity type
    $activity_type_id = CRM_Sepa_CustomData::getOptionValue('activity_type', 'sdd_update', 'name');
    if (!$activity_type_id) {
      // create activity type
      civicrm_api3('OptionValue', 'create', [
        'label'           => E::ts('SEPA Mandate Updated'),
        'name'            => 'sdd_update',
        'option_group_id' => 'activity_type',
      ]);
      $activity_type_id = CRM_Sepa_CustomData::getOptionValue('activity_type', 'sdd_update', 'name');
    }

    // compile activity
    $prefix = "[{$mandate['id']}] ";
    $mandate_link = CRM_Utils_System::url('civicrm/sepa/xmandate', 'reset=1&mid=' . $mandate['id'], TRUE);
    $mandate_ref = "<a href='$mandate_link'>{$mandate['reference']}</a>";
    $details = E::ts('The following changes have been applied to SDD mandate %1:', [1 => $mandate_ref]);
    $details .= '<ul><li>';
    $details .= implode('</li><li>', $detail_lines);
    $details .= '</li></ul>';

    // create activity
    civicrm_api3('Activity', 'create', [
      'source_record_id'   => $mandate['id'],
      'activity_type_id'   => $activity_type_id,
      'activity_date_time' => date('YmdHis'),
      'details'            => $details,
      'subject'            => $prefix . $subject,
      // completed
      'status_id'          => 2,
      'source_contact_id'  => CRM_Core_Session::getLoggedInContactID(),
      'target_id'          => $mandate['contact_id'],
    ]);
  }

  /**
   * changes the amount of a SEPA mandate
   *
   * @param int|string $mandate_id
   * @param float $adjusted_amount
   *
   * @return boolean success
   * @author endres -at- systopia.de
   * @deprecated in favour of modifyMandate
   */
  // phpcs:ignore Generic.Metrics.CyclomaticComplexity.TooHigh
  public static function adjustAmount(int|string $mandate_id, float $adjusted_amount): bool {
    $mandate_id = (int) $mandate_id;
    $contribution_id_pending = CRM_Core_PseudoConstant::getKey(
      'CRM_Contribute_BAO_Contribution',
      'contribution_status_id',
      'Pending'
    );

    // use a lock, in case somebody is batching just now
    $lock = SepaBatchLockManager::getInstance()->getLock();
    if (!$lock->acquire()) {
      CRM_Core_Session::setStatus(
        sprintf(E::ts('Cannot adjust mandate [%s], batching in progress!'), $mandate_id),
        E::ts('Error'),
        'error'
      );
      return FALSE;
    }

    // first, load the mandate
    $mandate = civicrm_api3('SepaMandate', 'getsingle', ['id' => $mandate_id]);
    if (isset($mandate['is_error'])) {
      CRM_Core_Session::setStatus(
        sprintf(E::ts("Cannot read mandate [%s]. Error was: '%s'"), $mandate_id, $mandate['error_message']),
        E::ts('Error'),
        'error'
      );
      return FALSE;
    }

    // check the mandate type
    if ($mandate['type'] != 'RCUR') {
      CRM_Core_Session::setStatus(
        E::ts('You can only adjust the amount of recurring contribution mandates.'),
        E::ts('Error'),
        'error'
      );
      return FALSE;
    }

    // load the contribution
    $contribution_id = $mandate['entity_id'];
    $contribution = civicrm_api3('ContributionRecur', 'getsingle', ['id' => $contribution_id]);
    if (isset($contribution['is_error']) && $contribution['is_error']) {
      CRM_Core_Session::setStatus(
        sprintf(
          E::ts("Cannot read contribution [%s]. Error was: '%s'"),
          $contribution_id,
          $contribution['error_message']
        ),
        E::ts('Error'),
        'error'
      );
      return FALSE;
    }

    // check the amount
    if ($adjusted_amount <= 0) {
      CRM_Core_Session::setStatus(E::ts('The amount cannot be changed to zero or less.'), E::ts('Error'), 'error');
      return FALSE;
    }

    // check the amount
    $old_amount = (float) $contribution['amount'];
    if ($old_amount == $adjusted_amount) {
      CRM_Core_Session::setStatus(
        E::ts('The requested amount is the same as the current one.'),
        E::ts('Error'),
        'error'
      );
      return FALSE;
    }

    // modify the amount in the recurring contribution
    $query = [
      'id'        => $contribution_id,
      'amount'    => $adjusted_amount,
      'currency'  => $contribution['currency'],
    ];
    $result = civicrm_api3('ContributionRecur', 'create', $query);
    if (!empty($result['is_error'])) {
      CRM_Core_Session::setStatus(
        sprintf(
          E::ts("Cannot modify recurring contribution [%s]. Error was: '%s'"),
          $contribution_id,
          $result['error_message']
        ),
        E::ts('Error'),
        'error'
      );
      return FALSE;
    }

    // find already created contributions. Those also need to be modified
    $contributions2adjust = [];
    $adjusted_ids = [];
    $find_need2adjust = "
    SELECT id
    FROM civicrm_contribution
    WHERE receive_date >= DATE(NOW())
      AND contribution_recur_id = $contribution_id
      AND contribution_status_id = $contribution_id_pending;";
    /** @var \CRM_Core_DAO $contributions2adjust_query */
    $contributions2adjust_query = CRM_Core_DAO::executeQuery($find_need2adjust);
    while ($contributions2adjust_query->fetch()) {
      $contributions2adjust[] = $contributions2adjust_query->id;
    }

    // ...and adjust them:
    foreach ($contributions2adjust as $contribution2adjust_id) {
      $update_result = civicrm_api3('Contribution', 'create', [
        'id'                     => $contribution2adjust_id,
        'total_amount'           => $adjusted_amount,
        'contribution_status_id' => $contribution_id_pending,
      ]);
      if (!empty($update_result['is_error'])) {
        CRM_Core_Session::setStatus(
          sprintf(
            E::ts("Cannot update scheduled contribution [%s]. Error was: '%s'"),
            $contribution2adjust_id,
            $update_result['error_message']
          ),
          E::ts('Error'),
          'warn'
        );
      }
      else {
        array_push($adjusted_ids, $contribution2adjust_id);
      }
    }

    if (count($adjusted_ids)) {
      CRM_Core_Session::setStatus(
        sprintf(E::ts('Successfully updated %d generated contributions.'), count($adjusted_ids)),
        E::ts('Mandate updated.'),
        'info'
      );
    }

    return TRUE;
  }

  /**
   * Give a (cache) ID of the sepa mandate belonging to this contribution (if any)
   *
   * @param int $contribution_id
   *   contribution to look up
   *
   * @return int
   *   mandate ID or 0
   */
  public static function getContributionMandateID(int $contribution_id): int {
    static $mandate_by_contribution_id = [];
    if (!isset($mandate_by_contribution_id[$contribution_id])) {
      // run a SQL query
      $mandate_id = CRM_Core_DAO::singleValueQuery("
      SELECT COALESCE(ooff_mandate.id, rcur_mandate.id)
      FROM civicrm_contribution contribution
      LEFT JOIN civicrm_contribution_recur recurring_contribution
             ON recurring_contribution.id = contribution.contribution_recur_id
      LEFT JOIN civicrm_sdd_mandate        rcur_mandate
             ON rcur_mandate.entity_table = 'civicrm_contribution_recur'
             AND rcur_mandate.entity_id = recurring_contribution.id
      LEFT JOIN civicrm_sdd_mandate        ooff_mandate
             ON ooff_mandate.entity_table = 'civicrm_contribution'
             AND ooff_mandate.entity_id = contribution.id
      WHERE contribution.id = {$contribution_id}");
      $mandate_by_contribution_id[$contribution_id] = (int) $mandate_id;
    }
    return $mandate_by_contribution_id[$contribution_id];
  }

  /**
   * Give a (cache) ID of the sepa mandate belonging to this recurring contribution (if any)
   *
   * @param int $recurring_contribution_id
   *   recurring contribution to look up
   *
   * @return int
   *   mandate ID or 0
   */
  public static function getRecurringContributionMandateID(int $recurring_contribution_id): int {
    static $mandate_by_rcontribution_id = [];
    if (!isset($mandate_by_rcontribution_id[$recurring_contribution_id])) {
      // run a SQL query
      $mandate_id = CRM_Core_DAO::singleValueQuery("
      SELECT mandate.id
      FROM civicrm_sdd_mandate mandate
      WHERE mandate.entity_table = 'civicrm_contribution_recur'
        AND  mandate.entity_id = {$recurring_contribution_id}");
      $mandate_by_rcontribution_id[$recurring_contribution_id] = (int) $mandate_id;
    }
    return $mandate_by_rcontribution_id[$recurring_contribution_id];
  }

  public static function getLastMandateOfContact(int $cid): array|bool {
    return SepaMandate::get(FALSE)
      ->addWhere('contact_id', '=', $cid)
      ->addOrderBy('id', 'DESC')
      ->setLimit(1)
      ->execute()
      ->first() ?? FALSE;
  }

  public static function isContributionMandate(array $mandate): bool {
    return $mandate['entity_table'] === 'civicrm_contribution';
  }

  public static function isContributionRecurMandate(array $mandate): bool {
    return $mandate['entity_table'] === 'civicrm_contribution_recur';
  }

  /**
   * @phpstan-return array<string, string>
   */
  public static function entityTableOptions(): array {
    return [
      'civicrm_contribution' => E::ts('Contribution'),
      'civicrm_contribution_recur' => E::ts('Recurring Contribution'),
    ];
  }

}
