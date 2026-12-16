<?php
/*-------------------------------------------------------+
| Project 60 - SEPA direct debit                         |
| Copyright (C) 2013-2018 SYSTOPIA                       |
| Author: B. Endres (endres -at- systopia.de)            |
| http://www.systopia.de/                                |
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
 * back office mandate manipulation form
 *
 * @todo this implementation should use the CiviCRM Form pattern
 *        and should be refactored
 *
 * @package CiviCRM_SEPA
 *
 */

use Civi\Api4\OptionValue;
use Civi\Api4\SepaMandate;
use CRM_Sepa_ExtensionUtil as E;

class CRM_Sepa_Page_EditMandate extends CRM_Core_Page {

  // phpcs:ignore Generic.Metrics.CyclomaticComplexity.MaxExceeded
  public function run(): void {
    CRM_Utils_System::setTitle(E::ts('Edit SEPA Mandate'));

    /** @var positive-int $mandateId */
    $mandateId = CRM_Utils_Request::retrieveValue('mid', 'Positive', isRequired: TRUE);

    // Note: CRM_Utils_Request::retrieve() cannot be used because of its special handling for "action".
    if (isset($_REQUEST['action'])) {
      /** @var string $action */
      $action = $_REQUEST['action'];
      if ($action === 'delete') {
        if ($this->deleteMandate($mandateId)) {
          $this->assign('deleted_mandate', $mandateId);
          $this->assign('sepa', ['id' => $mandateId]);
          parent::run();
          return;
        }
      }
      elseif ($action === 'end') {
        $this->endMandate($mandateId);
        $this->assign('action_performed', TRUE);
      }
      elseif ($action === 'validate') {
        $this->validateMandate($mandateId);
        $this->assign('action_performed', TRUE);
      }
      elseif ($action === 'cancel') {
        $this->cancelMandate($mandateId);
        $this->assign('action_performed', TRUE);
      }
      elseif ($action === 'adjustamount') {
        $this->adjustAmount($mandateId);
        $this->assign('action_performed', TRUE);
      }
      elseif ($action === 'changecyleday') {
        $this->changeCycleDay($mandateId);
        $this->assign('action_performed', TRUE);
      }
      elseif ($action === 'suspend') {
        SepaMandate::suspend()
          ->addWhere('id', '=', $mandateId)
          ->execute();
        CRM_Core_Session::setStatus(
          E::ts('The mandate has been set on hold.'),
          E::ts('Mandate set on hold'),
          'info'
        );
        $this->assign('action_performed', TRUE);
      }
      elseif ($action === 'reinstate') {
        $this->reinstateMandate($mandateId);
        $this->assign('action_performed', TRUE);
      }
      else {
        CRM_Core_Session::setStatus(
          sprintf(E::ts("Unknown action '%s'. Ignored."), $action),
          E::ts('Error'),
          'error'
        );
      }
    }

    // first, load the mandate
    try {
      // API4 SepaMandate.get checks Financial ACLs for corresponding (recurring) contribution.
      $mandate = SepaMandate::get(TRUE)
        ->addWhere('id', '=', $mandateId)
        ->execute()
        ->single();
    }
    catch (\CRM_Core_Exception $exception) {
      CRM_Core_Error::statusBounce(
        E::ts("Cannot read mandate [%1]. Error was: '%2'", [1 => $mandateId, 2 => $exception->getMessage()])
      );
    }

    // load the contribution
    $contribution_id = $mandate['entity_id'];
    $contribution_type = ($mandate['entity_table'] == 'civicrm_contribution') ? 'Contribution' : 'ContributionRecur';
    $contribution = civicrm_api3($contribution_type, 'getsingle', ['id' => $contribution_id]);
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
    }

    // load the mandate's contact
    $contact1 = civicrm_api3('Contact', 'getsingle', ['id' => $mandate['contact_id']]);
    if (isset($contact1['is_error']) && $contact1['is_error']) {
      CRM_Core_Session::setStatus(
        sprintf(E::ts("Cannot read contact [%s]. Error was: '%s'"), $mandate['contact_id'], $contact1['error_message']),
        E::ts('Error'),
        'error'
      );
    }

    // load the mandate's cancel reason(s)
    $mandate_cancel_reasons = [];
    if ($mandate['type'] == 'RCUR') {
      $contribution_recur_id = (int) $mandate['entity_id'];
      /** @var \CRM_Core_DAO $cancel_reason_query */
      $cancel_reason_query = CRM_Core_DAO::executeQuery(
        "SELECT note FROM civicrm_note
            WHERE entity_id = {$contribution_recur_id}
              AND entity_table = 'civicrm_contribution_recur'
              AND subject = 'cancel_reason'
            ORDER BY modified_date DESC;"
      );
      while ($cancel_reason_query->fetch()) {
        $mandate_cancel_reasons[] = $cancel_reason_query->note;
      }
    }

    // load the contribtion's contact
    if ($mandate['contact_id'] == $contribution['contact_id']) {
      $contact2 = $contact1;
    }
    else {
      $contact2 = civicrm_api3('Contact', 'getsingle', ['id' => $contribution['contact_id']]);
      if (isset($contact2['is_error']) && $contact2['is_error']) {
        CRM_Core_Session::setStatus(
          sprintf(
            E::ts("Cannot read contact [%s]. Error was: '%s'"),
            $contribution['contact_id'],
            $contact2['error_message']
          ),
          E::ts('Error'),
          'error'
        );
      }
    }

    // load the creditor
    $cycle_days = [];
    if (!empty($mandate['creditor_id'])) {
      $creditor = civicrm_api3('SepaCreditor', 'getsingle', ['id' => $mandate['creditor_id']]);
      if (!empty($creditor['is_error'])) {
        CRM_Core_Session::setStatus(
          sprintf(
            E::ts("Cannot read creditor [%s]. Error was: '%s'"),
            $mandate['creditor_id'],
            $creditor['error_message']
          ),
          E::ts('Error'),
          'error'
        );
      }
      else {
        $mandate['creditor_name'] = $creditor['label'];
        $cycle_days = CRM_Sepa_Logic_Settings::getListSetting('cycledays', range(1, 28), (int) $creditor['id']);
      }
    }

    // load the campaign
    if (isset($contribution['contribution_campaign_id']) && $contribution['contribution_campaign_id']) {
      $campaign_id = $contribution['contribution_campaign_id'];
    }
    elseif (isset($contribution['campaign_id']) && $contribution['campaign_id']) {
      $campaign_id = $contribution['campaign_id'];
    }
    if (isset($campaign_id)) {
      $campaign = civicrm_api3('Campaign', 'getsingle', ['id' => $campaign_id]);
      if (isset($campaign['is_error'])) {
        CRM_Core_Session::setStatus(
          sprintf(E::ts("Cannot read campaign [%s]. Error was: '%s'"), $campaign_id, $campaign['error_message']),
          E::ts('Error'),
          'error'
        );
      }
      else {
        $contribution['campaign'] = $campaign['title'];
      }
    }
    else {
      $contribution['campaign'] = '';
    }

    // prepare the data
    $mandate['status_text'] = CRM_Sepa_Logic_Status::translateMandateStatus($mandate['status'], TRUE);

    /** @var list<array{id: int, label: string, name: string}> $financialTypeOptions */
    $financialTypeOptions = Civi::entity('Contribution')->getOptions('financial_type_id');
    $financial_types = array_column($financialTypeOptions, 'label', 'id');

    $contact1['link'] = CRM_Utils_System::url('civicrm/contact/view', '&reset=1&cid=' . $contact1['id']);
    $contact2['link'] = CRM_Utils_System::url('civicrm/contact/view', '&reset=1&cid=' . $contact2['id']);
    $contribution['financial_type'] = $financial_types[$contribution['financial_type_id']];
    $is_recur = ($mandate['type'] === 'RCUR' || $mandate['entity_table'] === 'civicrm_contribution_recur');
    $this->assign('is_recur', $is_recur);

    if ($is_recur) {
      // this is a recurring contribution
      $contribution['link']      = CRM_Utils_System::url(
        'civicrm/contact/view/contributionrecur',
        '&reset=1&id=' . $contribution['id'] . '&cid=' . $contact2['id']
      );
      $contribution['currency']  = $contribution['currency'] ?? '';
      $contribution['cycle']     = CRM_Utils_SepaOptionGroupTools::getFrequencyText(
        (int) ($contribution['frequency_interval'] ?? 1),
        $contribution['frequency_unit'] ?? 'month',
        TRUE
      );
      $contribution['cycle_day_raw'] = $contribution['cycle_day'] ?? NULL;
      $contribution['cycle_day'] = CRM_Sepa_Logic_Batching::getCycleDay($contribution, (int) $mandate['creditor_id']);
      if (isset($contribution['next_sched_contribution_date'])) {
        // the date is enough
        $contribution['next_sched_contribution_date'] = substr($contribution['next_sched_contribution_date'], 0, 10);
      }
      else {
        $contribution['next_sched_contribution_date'] = E::ts('None');
      }
      if (isset($contribution['end_date']) && $contribution['end_date']) {
        $contribution['default_end_date'] = date('Y-m-d', strtotime($contribution['end_date']));
      }
      else {
        $contribution['default_end_date'] = date('Y-m-d');
      }
      $contribution['receive_date'] = $contribution['receive_date'] ?? ($contribution['start_date'] ?? '');
    }
    else {
      // this is a simple contribution
      $contribution['link'] = CRM_Utils_System::url(
        'civicrm/contact/view/contribution',
        'reset=1&action=view&id=' . $contribution['id'] . '&cid=' . $contact2['id']
      );
      $contribution['amount'] = $contribution['total_amount'] ?? 0;
      $contribution['currency'] = $contribution['currency'] ?? '';
      $contribution['receive_date'] = $contribution['receive_date'] ?? '';
    }

    // load eligible templates
    // first: the default template
    $template_entry = civicrm_api3('OptionValue', 'getsingle', [
      'option_group_name' => 'msg_tpl_workflow_contribution',
      'name'              => 'sepa_mandate_pdf',
    ]);
    $tpl_ids = [];
    if (!empty($template_entry['id'])) {
      $query = "SELECT `id`, `msg_title`, `msg_subject`
              FROM   `civicrm_msg_template`
              WHERE  `is_active` = 1
              AND (  (`workflow_id` = '{$template_entry['id']}')
                  OR (`msg_title` LIKE 'SEPA%' AND `workflow_id` IS NULL) );";
      /** @var \CRM_Core_DAO $result */
      $result = CRM_Core_DAO::executeQuery($query);
      while ($result->fetch()) {
        $tpl_ids[] = [$result->id, $result->msg_title];
      }
    }

    $this->assign('sepa', $mandate);
    $this->assign('contribution', $contribution);
    $this->assign('contact1', $contact1);
    $this->assign('contact2', $contact2);
    $this->assign('mandate_cancel_reasons', $mandate_cancel_reasons);
    $this->assign('can_delete', CRM_Core_Permission::check('delete sepa mandates'));
    $this->assign('can_modify', CRM_Sepa_Logic_Settings::getSetting('allow_mandate_modification'));
    $this->assign('sepa_templates', $tpl_ids);
    $this->assign('cycle_days', $cycle_days);

    $this->assign('pending_label', $this->getPendingLabel());
    $this->assign('on_hold_label', $this->getOnHoldLabel());

    parent::run();
  }

  private function reinstateMandate(int $mandateId): void {
    $transaction = \CRM_Core_Transaction::create();
    $transaction->run(function () use ($mandateId) {
      SepaMandate::reinstate()->addWhere('id', '=', $mandateId)->execute();

      $collectOutstanding = (bool) CRM_Utils_Request::retrieveValue('collect_outstanding', 'Boolean', FALSE);
      if ($collectOutstanding) {
        SepaMandate::collectOutstanding()->addWhere('id', '=', $mandateId)->execute();
      }

      CRM_Core_Session::setStatus(
        E::ts('The mandate has been reinstated.'),
        E::ts('Mandate reinstated'),
        'info'
      );
    });
  }

  /**
   * Validate the given mandate (if in status PENDING), i.e.:
   *  - set status to FRST/INIT (depending on type)
   *  - set validation date
   *
   * @throws Exception
   *   If anything is wrong.
   */
  private function validateMandate(int $mandate_id): void {
    // first, load the mandate
    $mandate = civicrm_api3('SepaMandate', 'getsingle', ['id' => $mandate_id]);

    // make sure it's in the right status
    if ($mandate['status'] != 'INIT') {
      throw new Exception('Mandate is not in status INIT');
    }

    // prepare the change data
    $update = [
      'id' => $mandate_id,
      'validation_date' => date('YmdHis'),
    ];

    // determine the correct status
    if ($mandate['type'] == 'RCUR') {
      $update['status'] = 'FRST';
    }
    elseif ($mandate['type'] == 'OOFF') {
      $update['status'] = 'OOFF';
    }
    else {
      throw new Exception("Unexpected mandate type {$mandate['type']}");
    }

    // apply change
    civicrm_api3('SepaMandate', 'create', $update);

    // inform user
    CRM_Core_Session::setStatus(
        E::ts('Mandate [%1] was validated/activated.', [1 => $mandate_id]),
        E::ts('Success'),
        'info');
  }

  // phpcs:ignore Generic.Metrics.CyclomaticComplexity.TooHigh
  private function deleteMandate(int $mandateId): bool {
    if (!CRM_Core_Permission::check('delete sepa mandates')) {
      CRM_Core_Session::setStatus(E::ts('You do not have permission to delete this mandate.'), E::ts('Error'), 'error');
      return FALSE;
    }

    // first, load the mandate
    $mandate = civicrm_api3('SepaMandate', 'getsingle', ['id' => $mandateId]);
    if (isset($mandate['is_error']) && $mandate['is_error']) {
      CRM_Core_Session::setStatus(
        sprintf(E::ts("Cannot read mandate [%s]. Error was: '%s'"), $mandateId, $mandate['error_message']),
        E::ts('Error'),
        'error'
      );
      return FALSE;
    }

    if (!($mandate['status'] === 'INIT' || $mandate['status'] === 'OOFF' || $mandate['status'] === 'FRST')) {
      CRM_Core_Session::setStatus(
        sprintf(E::ts('Mandate [%s] is already in use! It cannot be deleted.'), $mandateId),
        E::ts('Error'),
        'error'
      );
      return FALSE;
    }

    $transaction = new CRM_Core_Transaction();
    try {
      // then, delete the mandate
      // TODO: move the following into API or BAO
      $delete = civicrm_api3('SepaMandate', 'delete', ['id' => $mandate['id']]);
      if (isset($delete['is_error']) && $delete['is_error']) {
        throw new CRM_Core_Exception(sprintf(E::ts("Error deleting mandate: '%s'"), $delete['error_message']));
      }

      $rcontribution_count = 0;
      $contributions = [];

      // start by deleting the contributions
      if ($mandate['type'] == 'RCUR') {
        $cquery = civicrm_api3('Contribution', 'get',
          ['contribution_recur_id' => $mandate['entity_id'], 'option.limit' => 999]);
        if (isset($cquery['is_error']) && $cquery['is_error']) {
          throw new CRM_Core_Exception(
            sprintf(E::ts("Cannot find contributions. Error was: '%s'"), $cquery['error_message'])
          );
        }

        foreach ($cquery['values'] as $contribution) {
          $delete = civicrm_api3('Contribution', 'delete',
            ['id' => $contribution['id']]);
          if (isset($delete['is_error']) && $delete['is_error']) {
            throw new CRM_Core_Exception(
              sprintf(E::ts("Error deleting contribution [%s]: '%s'"), $contribution['id'], $delete['error_message'])
            );
          }
          array_push($contributions, $contribution['id']);
        }

        $delete = civicrm_api3('ContributionRecur', 'delete',
          ['id' => $mandate['entity_id']]);
        if (isset($delete['is_error']) && $delete['is_error']) {
          throw new CRM_Core_Exception(
            sprintf(E::ts("Error deleting recurring contribution: '%s'"), $delete['error_message'])
          );
        }
        $rcontribution_count = 1;
      }
      else {
        $delete = civicrm_api3('Contribution', 'delete',
          ['id' => $mandate['entity_id']]);
        if (isset($delete['is_error']) && $delete['is_error']) {
          throw new CRM_Core_Exception(
            sprintf(E::ts("Error deleting contribution [%s]: '%s'"), $mandate['entity_id'], $delete['error_message'])
          );
        }
        array_push($contributions, $mandate['entity_id']);
      }

      // remove all contributions from the groups
      $contribution_id_list = implode(',', $contributions);
      if (strlen($contribution_id_list) > 0) {
        CRM_Core_DAO::executeQuery(
          "DELETE FROM civicrm_sdd_contribution_txgroup
            WHERE contribution_id IN ($contribution_id_list);"
        );
      }

      CRM_Core_Session::setStatus(sprintf(
        E::ts('Succesfully deleted mandate [%s] and %s associated contribution(s)'),
        $mandateId,
        (count($contributions) + $rcontribution_count)
      ), E::ts('Mandate deleted'), 'info');

      return TRUE;
    }
    catch (\Throwable $e) {
      // @ignoreException
      $transaction->rollback();
      CRM_Core_Session::setStatus(
        sprintf(E::ts("Error deleting mandate: '%s'"), $e->getMessage()),
        E::ts('Error'),
        'error'
      );
      return FALSE;
    }
  }

  public function endMandate(int $mandate_id): void {
    $end_date = (string) $_REQUEST['end_date'];
    if ($end_date) {
      if (isset($_REQUEST['end_reason'])) {
        CRM_Sepa_BAO_SEPAMandate::terminateMandate($mandate_id, $end_date, (string) $_REQUEST['end_reason']);
      }
      else {
        CRM_Sepa_BAO_SEPAMandate::terminateMandate($mandate_id, $end_date);
      }
    }
    else {
      CRM_Core_Session::setStatus(E::ts('You need to provide an end date.'), E::ts('Error'), 'error');
    }
  }

  private function cancelMandate(int $mandateId): void {
    $cancel_reason = (string) $_REQUEST['cancel_reason'];
    if ($cancel_reason) {
      CRM_Sepa_BAO_SEPAMandate::terminateMandate($mandateId, date('Y-m-d'), $cancel_reason);
    }
    else {
      CRM_Core_Session::setStatus(E::ts('You need to provide a cancel reason.'), E::ts('Error'), 'error');
    }
  }

  private function adjustAmount(int $mandateId): void {
    // check if we are allowed to...
    if (CRM_Sepa_Logic_Settings::getSetting('allow_mandate_modification')) {
      $adjusted_amount = (float) $_REQUEST['adjust_amount'];
      if ($adjusted_amount > 0) {
        if (CRM_Sepa_BAO_SEPAMandate::modifyMandate($mandateId, ['amount' => $adjusted_amount])) {
          CRM_Core_Session::setStatus(
            E::ts('The amount of this mandate was modified. You should send out a new prenotification to the debtor.'),
            E::ts('Advice'),
            'info'
          );
        }
      }
      else {
        CRM_Core_Session::setStatus(E::ts('Invalid amount. Mandate not modified.'), E::ts('Error'), 'error');
      }
    }
    else {
      CRM_Core_Session::setStatus(
        // phpcs:ignore Generic.Files.LineLength.TooLong
        E::ts('Modifying an existing mandate is currently not allowed. You can change this on the SEPA settings page.'),
        E::ts('Error'),
        'error'
      );
    }
  }

  private function changeCycleDay(int $mandateId): void {
    if (CRM_Sepa_Logic_Settings::getSetting('allow_mandate_modification')) {
      $new_cycle_day = $_REQUEST['new_cycle_day'];
      $statuses = CRM_Sepa_BAO_SEPAMandate::modifyMandate($mandateId, ['cycle_day' => $new_cycle_day]);
      foreach ($statuses as $status) {
        CRM_Core_Session::setStatus($status, '', 'info');
      }
    }
    else {
      CRM_Core_Session::setStatus(
        // phpcs:ignore Generic.Files.LineLength.TooLong
        E::ts('Modifying an existing mandate is currently not allowed. You can change this on the SEPA settings page.'),
        E::ts('Error'),
        'error'
      );
    }
  }

  private function getPendingLabel(): string {
    return OptionValue::get(FALSE)
      ->addSelect('label')
      ->addWhere('option_group_id.name', '=', 'contribution_status')
      ->addWhere('name', '=', 'Pending')
      ->execute()
      ->single()['label'];
  }

  private function getOnHoldLabel(): string {
    $field = CRM_Core_BAO_CustomField::getFieldByName('sepa_contribution.is_on_hold');
    assert(NULL !== $field);

    return $field['label'];
  }

}
