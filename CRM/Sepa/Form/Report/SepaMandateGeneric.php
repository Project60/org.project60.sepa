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

use CRM_Sepa_ExtensionUtil as E;

/**
 * Generic report on SEPA mandates
 */
class CRM_Sepa_Form_Report_SepaMandateGeneric extends CRM_Report_Form {

  /**
   * generic constructor
   */
  public function __construct() {
    $this->_initColumns();
    $this->_groupFilter = TRUE;
    $this->_tagFilter = TRUE;
    parent::__construct();
  }

  /**
   * internal function to init the configuration array (_columns)
   *
   * @return void
   */
  protected function _initColumns() {
    $this->_columns = [
      'civicrm_sdd_mandate' => [
        'dao' => 'CRM_Sepa_DAO_SEPAMandate',
        'fields' => [
          'reference' => [
            'title' => E::ts('Mandate Reference'),
            'default' => TRUE,
            'no_repeat' => TRUE,
          ],
          'id' => [
            'title' => E::ts('Mandate ID'),
            'required' => TRUE,
            'no_display' => TRUE,
          ],
          'mandate_type' => [
            'name'  => 'type',
            'title' => E::ts('Type'),
          ],
          'status' => [
            'title' => E::ts('Mandate Status'),
          ],
          'account_holder' => [
            'title' => E::ts('Account Holder'),
          ],
          'iban' => [
            'title' => E::ts('IBAN'),
          ],
          'bic' => [
            'title' => E::ts('BIC'),
          ],
          'source' => [
            'title' => E::ts('Source'),
          ],
          'date' => [
            'title' => E::ts('Signature Date'),
          ],
          'creation_date' => [
            'title' => E::ts('Creation Date'),
          ],
          'validation_date' => [
            'title' => E::ts('Validation Date'),
          ],
          'amount' => [
            'dbAlias' => 'amount',
            'title'   => E::ts('Amount'),
            'type'    => CRM_Utils_Type::T_FLOAT,
          ],
          'status_id' => [
            'dbAlias' => 'status_id',
            'title'   => E::ts('Contribution Status'),
            'type'    => CRM_Utils_Type::T_INT,
          ],
        ],
        'filters' => [
          'reference' => [
            'name' => 'reference',
            'type' => CRM_Utils_Type::T_STRING,
            'operatorType' => CRM_Report_Form::OP_STRING,
            'title' => E::ts('Mandate Reference'),
          ],
          'mandate_type' => [
            'name' => 'type',
            'title' => E::ts('Type'),
            'type' => CRM_Utils_Type::T_STRING,
            'operatorType' => CRM_Report_Form::OP_SELECT,
            'options' => [
              ''         => E::ts('Any'),
              'OOFF'     => E::ts('One-off'),
              'RCUR'     => E::ts('Recurring'),
            ],
          ],
          'status' => [
            'name' => 'status',
            'title' => E::ts('Mandate Status'),
            'type' => CRM_Utils_Type::T_STRING,
            'operatorType' => CRM_Report_Form::OP_MULTISELECT,
            'options' => CRM_Sepa_Logic_Status::getStatusSelectorOptions(TRUE),
          ],
          'account_holder' => [
            'name' => 'account_holder',
            'type' => CRM_Utils_Type::T_STRING,
            'operatorType' => CRM_Report_Form::OP_STRING,
            'title' => E::ts('Account Holder'),
          ],
          'iban' => [
            'name' => 'iban',
            'type' => CRM_Utils_Type::T_STRING,
            'operatorType' => CRM_Report_Form::OP_STRING,
            'title' => E::ts('IBAN'),
          ],
          'bic' => [
            'name' => 'bic',
            'type' => CRM_Utils_Type::T_STRING,
            'operatorType' => CRM_Report_Form::OP_STRING,
            'title' => E::ts('BIC'),
          ],
          'source' => [
            'name' => 'source',
            'type' => CRM_Utils_Type::T_STRING,
            'operatorType' => CRM_Report_Form::OP_STRING,
            'title' => E::ts('Source'),
          ],
          'date' => [
            'title' => E::ts('Signature Date'),
            'operatorType' => CRM_Report_Form::OP_DATE,
            'type' => CRM_Utils_Type::T_DATE,
          ],
          'creation_date' => [
            'title' => E::ts('Creation Date'),
            'operatorType' => CRM_Report_Form::OP_DATE,
            'type' => CRM_Utils_Type::T_DATE,
          ],
          'validation_date' => [
            'title' => E::ts('Validation Date'),
            'operatorType' => CRM_Report_Form::OP_DATE,
            'type' => CRM_Utils_Type::T_DATE,
          ],
          'amount' => [
            'dbAlias' => 'amount',
            'title' => E::ts('Amount'),
            'type'  => CRM_Utils_Type::T_FLOAT,
            'operatorType' => CRM_Report_Form::OP_FLOAT,
          ],
          'status_id' => [
            'dbAlias' => 'status_id',
            'title' => E::ts('Contribution Status'),
            'type' => CRM_Utils_Type::T_INT,
            'operatorType' => CRM_Report_Form::OP_MULTISELECT,
            'options' => CRM_Core_OptionGroup::values('contribution_status'),
          ],
        ],
        'order_bys' => [
          'reference' => [
            'title' => E::ts('Mandate Reference'),
          ],
          'mandate_type' => [
            'name'  => 'type',
            'title' => E::ts('Type'),
          ],
          'bic' => [
            'name'  => 'bic',
            'title' => E::ts('BIC'),
          ],
          'status' => [
            'title' => E::ts('Mandate Status'),
          ],
          'date' => [
            'title' => E::ts('Signature Date'),
          ],
          'creation_date' => [
            'title' => E::ts('Creation Date'),
          ],
          'validation_date' => [
            'title' => E::ts('Validation Date'),
          ],
        ],
        'grouping' => 'mandate-fields',
      ],

      'civicrm_contact' => [
        'dao' => 'CRM_Contact_DAO_Contact',
        'fields' => [
          'sort_name' => [
            'title' => E::ts('Contact Name'),
            'default' => TRUE,
          ],
          'id' => [
            'no_display' => TRUE,
            'required' => TRUE,
          ],
        ],
        'filters' => [
          'sort_name' => [
            'title' => E::ts('Contact Name'),
            'operator' => 'like',
          ],
          'id' => [
            'title' => E::ts('Contact ID'),
            'type' => CRM_Utils_Type::T_INT,
          ],
        ],
        'order_bys' => [
          'sort_name' => [
            'title' => E::ts('Contact Name'),
          ],
          'id' => [
            'title' => E::ts('Contact ID'),
          ],
        ],
        'grouping' => 'contact-fields',
      ],
    ];

    foreach ($this->_columns as &$table) {
      foreach ($table['filters'] as $fName => &$fDef) {
        if (!isset($fDef['name'])) {
          $fDef['name'] = $fName;
        }
      }
    }
  }

  /**
   * generate select clause
   */
  public function select() {
    $select = $this->_columnHeaders = [];

    foreach ($this->_columns as $tableName => $table) {
      if (array_key_exists('fields', $table)) {
        foreach ($table['fields'] as $fieldName => $field) {
          $select_clause = $this->_getSelectClause($fieldName, $field, $tableName);
          if ($select_clause) {
            $select[] = $select_clause;
          }
        }
      }
    }

    $this->_select = 'SELECT ' . implode(', ', $select) . ' ';
  }

  /**
   * get individual select clauses
   *
   * @param string $fieldName
   * @param array<string, mixed> $field
   * @param string $tableName
   *
   * @return string|null
   */
  public function _getSelectClause($fieldName, $field, $tableName) {
    // add amount from either OOFF or RCUR
    if ($fieldName == 'amount') {
      $this->_columnHeaders['amount']['title'] = $field['title'];
      $this->_columnHeaders['amount']['type']  = $field['type'] ?? NULL;
      return 'IF(
        civicrm_contribution.id IS NOT NULL,
        civicrm_contribution.total_amount,
        civicrm_contribution_recur.amount) AS amount';
    }

    // add status from either OOFF or RCUR
    if ($fieldName == 'status_id') {
      $this->_columnHeaders['status_id']['title'] = $field['title'];
      $this->_columnHeaders['status_id']['type']  = $field['type'] ?? NULL;
      return 'IF(
          civicrm_contribution.id IS NOT NULL,
          civicrm_contribution.contribution_status_id,
          civicrm_contribution_recur.contribution_status_id
        ) AS status_id';
    }

    // Fallback: generic selector
    if (!empty($field['required']) || !empty($this->_params['fields'][$fieldName])) {
      $this->_columnHeaders["{$tableName}_{$fieldName}"]['title'] = $field['title'];
      $this->_columnHeaders["{$tableName}_{$fieldName}"]['type'] = $field['type'] ?? NULL;
      return "{$field['dbAlias']} as {$tableName}_{$fieldName}";
    }

    return NULL;
  }

  public function from() {
    $this->_from = "
         FROM  civicrm_sdd_mandate {$this->_aliases['civicrm_sdd_mandate']} {$this->_aclFrom}
               INNER JOIN civicrm_contact {$this->_aliases['civicrm_contact']}
                          ON {$this->_aliases['civicrm_contact']}.id =
                             {$this->_aliases['civicrm_sdd_mandate']}.contact_id
               LEFT JOIN civicrm_contribution
                          ON 'civicrm_contribution' = {$this->_aliases['civicrm_sdd_mandate']}.entity_table
                          AND civicrm_contribution.id = {$this->_aliases['civicrm_sdd_mandate']}.entity_id
               LEFT JOIN civicrm_contribution_recur
                          ON 'civicrm_contribution_recur' = {$this->_aliases['civicrm_sdd_mandate']}.entity_table
                          AND civicrm_contribution_recur.id = {$this->_aliases['civicrm_sdd_mandate']}.entity_id
         ";
  }

  /**
   * internal function to generate where clauses
   *
   * @param string $fieldName
   * @param array<string, mixed> $field
   *
   * @return string|null
   */
  // phpcs:ignore Generic.Metrics.CyclomaticComplexity.MaxExceeded
  protected function _getWhereClause($fieldName, $field) {
    $clause = NULL;
    if ($fieldName === 'status_id') {
      if (!empty($this->_params["{$fieldName}_value"])) {
        /** @var string $base_clause */
        $base_clause = $this->whereClause($field,
            $this->_params["{$fieldName}_op"] ?? NULL,
            $this->_params["{$fieldName}_value"],
            $this->_params["{$fieldName}_min"] ?? NULL,
            $this->_params["{$fieldName}_max"] ?? NULL
          );

        // since either OOFF or RCUR is always NULL, we can just use OR...
        $ooff_clause = preg_replace("#$fieldName#", 'civicrm_contribution.contribution_status_id', $base_clause);
        $rcur_clause = preg_replace("#$fieldName#", 'civicrm_contribution_recur.contribution_status_id', $base_clause);
        $clause = "( $ooff_clause OR $rcur_clause )";
      }
    }

    elseif ($fieldName === 'status') {
      if (!empty($this->_params["{$fieldName}_value"])) {
        $mandate_status_values = [];
        foreach ($this->_params["{$fieldName}_value"] as $status_value) {
          $more_mandate_status_values = CRM_Sepa_Logic_Status::translateToMandateStatus($status_value);
          $mandate_status_values = array_merge($mandate_status_values, $more_mandate_status_values);
        }

        $mandate_status_list = '"' . implode('","', $mandate_status_values) . '"';
        $clause = "( `status` IN ($mandate_status_list) )";
      }
    }

    elseif ($fieldName === 'amount') {
      if (!empty($this->_params["{$fieldName}_value"])) {
        /** @var string $base_clause */
        $base_clause = $this->whereClause($field,
            $this->_params["{$fieldName}_op"] ?? NULL,
            $this->_params["{$fieldName}_value"],
            $this->_params["{$fieldName}_min"] ?? NULL,
            $this->_params["{$fieldName}_max"] ?? NULL
          );

        // since either OOFF or RCUR is always NULL, we can just use OR...
        $ooff_clause = preg_replace("#$fieldName#", 'civicrm_contribution.total_amount', $base_clause);
        $rcur_clause = preg_replace("#$fieldName#", 'civicrm_contribution_recur.amount', $base_clause);
        $clause = "( $ooff_clause OR $rcur_clause )";
      }
    }

    elseif (($field['operatorType'] ?? NULL) & CRM_Utils_Type::T_DATE) {
      $relative = $this->_params["{$fieldName}_relative"] ?? NULL;
      $from     = $this->_params["{$fieldName}_from"] ?? NULL;
      $to       = $this->_params["{$fieldName}_to"] ?? NULL;

      $clause = $this->dateClause(
        $field['name'] ?? $fieldName,
        $relative,
        $from,
        $to,
        $field['type'] ?? NULL
      );
    }

    else {
      $op = $this->_params["{$fieldName}_op"] ?? NULL;
      if ($op) {
        $clause = $this->whereClause($field,
          $op,
          $this->_params["{$fieldName}_value"] ?? NULL,
          $this->_params["{$fieldName}_min"] ?? NULL,
          $this->_params["{$fieldName}_max"] ?? NULL
        );
      }
    }

    return $clause;
  }

  /**
   * internal function to generate where clauses
   *
   * @param list<string> $clauses
   *
   * @return void
   */
  protected function _extendWhereClause(&$clauses) {
    // Nothin to do here
  }

  /**
   * build generic WHERE clause
   */
  public function where() {
    $clauses = [];
    foreach ($this->_columns as $tableName => $table) {
      if (array_key_exists('filters', $table)) {
        foreach ($table['filters'] as $fieldName => $field) {
          $clause = $this->_getWhereClause($fieldName, $field);
          if (!empty($clause)) {
            $clauses[] = $clause;
          }
        }
      }
    }

    // add some more if needed
    $this->_extendWhereClause($clauses);

    if (empty($clauses)) {
      $this->_where = 'WHERE ( 1 ) ';
    }
    else {
      $this->_where = 'WHERE ' . implode(' AND ', $clauses);
    }

    if ($this->_aclWhere) {
      $this->_where .= " AND {$this->_aclWhere} ";
    }
  }

  public function postProcess() {

    $this->beginPostProcess();

    // get the acl clauses built before we assemble the query
    $sql = $this->buildQuery(TRUE);

    $rows = [];
    $this->buildRows($sql, $rows);

    $this->formatDisplay($rows);
    $this->doTemplateAssignment($rows);
    $this->endPostProcess($rows);
  }

  // phpcs:ignore Generic.Metrics.CyclomaticComplexity.TooHigh
  public function alterDisplay(&$rows) {
    $contribution_status = CRM_Core_OptionGroup::values('contribution_status');

    // custom code to alter rows
    $entryFound = FALSE;
    $checkList = [];
    foreach ($rows as $rowNum => $row) {

      if (!empty($this->_noRepeats) && $this->_outputMode !== 'csv') {
        // not repeat contact display names if it matches with the one
        // in previous row
        $repeatFound = FALSE;
        foreach ($row as $colName => $colVal) {
          if (!empty($checkList[$colName]) &&
            is_array($checkList[$colName]) &&
            in_array($colVal, $checkList[$colName], TRUE)
          ) {
            $rows[$rowNum][$colName] = '';
            $repeatFound = TRUE;
          }
          if (in_array($colName, $this->_noRepeats, TRUE)) {
            $checkList[$colName][] = $colVal;
          }
        }
      }

      // alter mandate status
      if (
        array_key_exists('civicrm_sdd_mandate_status', $row) &&
        $row['civicrm_sdd_mandate_status'] !== NULL &&
        $row['civicrm_sdd_mandate_status'] !== ''
      ) {
        $rows[$rowNum]['civicrm_sdd_mandate_status'] = CRM_Sepa_Logic_Status::translateMandateStatus(
          (string) $row['civicrm_sdd_mandate_status'],
          TRUE
        );
      }

      // alter contribution status
      if (
        array_key_exists('status_id', $row) &&
        $row['status_id'] !== NULL &&
        isset($contribution_status[$row['status_id']])
      ) {
        $rows[$rowNum]['status_id'] = $contribution_status[$row['status_id']];
      }

      // alter amount
      if (array_key_exists('amount', $row) && $row['amount'] !== NULL && $row['amount'] !== '') {
        $rows[$rowNum]['amount'] = CRM_Utils_Money::format($row['amount']);
      }

      // add mandate link
      if (array_key_exists('civicrm_sdd_mandate_reference', $row) &&
        array_key_exists('civicrm_sdd_mandate_id', $row)
      ) {
        $url = CRM_Utils_System::url(
          'civicrm/sepa/xmandate',
          'mid=' . $row['civicrm_sdd_mandate_id'],
          $this->_absoluteUrl
        );
        $rows[$rowNum]['civicrm_sdd_mandate_reference_link'] = $url;
        $rows[$rowNum]['civicrm_sdd_mandate_reference_hover'] = E::ts('View Mandate Options.');
      }

      // add contact link
      if (array_key_exists('civicrm_contact_sort_name', $row) &&
        $rows[$rowNum]['civicrm_contact_sort_name'] &&
        array_key_exists('civicrm_contact_id', $row)
      ) {
        $url = CRM_Utils_System::url(
          'civicrm/contact/view',
          'reset=1&cid=' . $row['civicrm_contact_id'],
          $this->_absoluteUrl
        );
        $rows[$rowNum]['civicrm_contact_sort_name_link'] = $url;
        $rows[$rowNum]['civicrm_contact_sort_name_hover'] = E::ts('View Contact Summary for this Contact.');
        $entryFound = TRUE;
      }

      if (!$entryFound) {
        break;
      }
    }
  }

}
