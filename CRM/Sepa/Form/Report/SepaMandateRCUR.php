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
 * Report on OOFF SEPA mandates
 */
class CRM_Sepa_Form_Report_SepaMandateRCUR extends CRM_Sepa_Form_Report_SepaMandateGeneric {

  /**
   * internal function to init the configuration array (_columns)
   */
  protected function _initColumns() {
    parent::_initColumns();

    // remove filter for type (always OOFF)
    unset($this->_columns['civicrm_sdd_mandate']['fields']['mandate_type']);
    unset($this->_columns['civicrm_sdd_mandate']['filters']['mandate_type']);

    // remove contribution status ID (will be added as separate column)
    unset($this->_columns['civicrm_sdd_mandate']['fields']['status_id']);
    unset($this->_columns['civicrm_sdd_mandate']['filters']['status_id']);

    // remove contribution amount (will be added as separate column)
    unset($this->_columns['civicrm_sdd_mandate']['fields']['amount']);
    unset($this->_columns['civicrm_sdd_mandate']['filters']['amount']);

    // cycle days
    $cycle_days = [];
    for ($i = 1; $i <= 31; $i++) {
      $cycle_days[(string) $i] = (string) $i;
    }

    // cycle intervals
    $cycle_intervals = [
      '1 month'  => CRM_Utils_SepaOptionGroupTools::getFrequencyText(1, 'month', TRUE),
      '3 month'  => CRM_Utils_SepaOptionGroupTools::getFrequencyText(3, 'month', TRUE),
      '4 month'  => CRM_Utils_SepaOptionGroupTools::getFrequencyText(4, 'month', TRUE),
      '6 month'  => CRM_Utils_SepaOptionGroupTools::getFrequencyText(6, 'month', TRUE),
      '12 month' => CRM_Utils_SepaOptionGroupTools::getFrequencyText(12, 'month', TRUE),
    ];

    /** @var list<array{id: int, label: string, name: string}> $financialTypeOptions */
    $financialTypeOptions = Civi::entity('Contribution')->getOptions('financial_type_id');
    $financialTypes = array_column($financialTypeOptions, 'label', 'id');

    /** @var list<array{id: int, label: string, name: string}> $contributionStatusOptions */
    $contributionStatusOptions = Civi::entity('Contribution')->getOptions('contribution_status_id');
    $contributionStatuses = array_column($contributionStatusOptions, 'label', 'id');

    $this->_columns['civicrm_contribution_recur'] = [
      'dao' => 'CRM_Contribute_BAO_ContributionRecur',
      'fields' => [
        'financial_type_id' => [
          'title' => E::ts('Financial Type'),
          'default' => TRUE,
        ],
        'campaign_id' => [
          'title' => E::ts('Campaign'),
        ],
        'cycle_day' => [
          'title' => E::ts('Cycle Day'),
        ],
        'recurring_contribution_status_id' => [
          'name'  => 'recurring_contribution_status_id',
          'title' => E::ts('Recurring Contribution Status'),
        ],
        'start_date' => [
          'title' => E::ts('Start Date'),
        ],
        'end_date' => [
          'title' => E::ts('End Date'),
        ],
        'cancel_reasons' => [
          'title' => E::ts('Cancel Reason(s)'),
        ],
        'currency' => [
          'title' => E::ts('Currency'),
          'required' => TRUE,
          'no_display' => TRUE,
        ],
        'trxn_id' => [
          'title' => E::ts('Transaction ID'),
        ],
        'installment_amount' => [
          'dbAlias' => 'amount',
          'title' => E::ts('Installment Amount'),
        ],
        'cycle_interval' => [
          'title' => E::ts('Cycle Interval'),
        ],
      ],
      'filters' => [
        'start_date' => [
          'name' => 'start_date',
          'title' => E::ts('Start Date'),
          'operatorType' => CRM_Report_Form::OP_DATE,
          'type' => CRM_Utils_Type::T_DATE,
        ],
        'end_date' => [
          'name' => 'end_date',
          'title' => E::ts('End Date'),
          'operatorType' => CRM_Report_Form::OP_DATE,
          'type' => CRM_Utils_Type::T_DATE,
        ],
        'financial_type_id' => [
          'title' => E::ts('Financial Type'),
          'operatorType' => CRM_Report_Form::OP_MULTISELECT,
          'options' => $financialTypes,
          'type' => CRM_Utils_Type::T_INT,
        ],
        'cycle_interval' => [
          'name' => 'cycle_interval',
          'dbAlias' => 'cycle_interval',
          'title' => E::ts('Cycle Interval'),
          'operatorType' => CRM_Report_Form::OP_MULTISELECT,
          'options' => $cycle_intervals,
          'type' => CRM_Utils_Type::T_STRING,
        ],
        'cycle_day' => [
          'title' => E::ts('Cycle Days'),
          'operatorType' => CRM_Report_Form::OP_MULTISELECT,
          'options' => $cycle_days,
          'type' => CRM_Utils_Type::T_INT,
        ],
        'campaign_id' => [
          'title' => E::ts('Campaign'),
          'operatorType' => CRM_Report_Form::OP_MULTISELECT,
          'options' => CRM_Campaign_BAO_Campaign::getCampaigns(),
          'type' => CRM_Utils_Type::T_INT,
        ],
        'recurring_contribution_status_id' => [
          'title' => E::ts('Recurring Contribution Status'),
          'operatorType' => CRM_Report_Form::OP_MULTISELECT,
          'options' => $contributionStatuses,
          'type' => CRM_Utils_Type::T_INT,
        ],
        'cancel_reasons' => [
          'dbAlias' => 'cancel_reasons',
          'type' => CRM_Utils_Type::T_STRING,
          'operatorType' => CRM_Report_Form::OP_STRING,
          'title' => E::ts('Cancel Reason(s)'),
        ],
        'installment_amount' => [
          'dbAlias' => 'amount',
          'title' => E::ts('Installment Amount'),
          'type'  => CRM_Utils_Type::T_FLOAT,
          'operatorType' => CRM_Report_Form::OP_FLOAT,
        ],
      ],
      'order_bys' => [
        'financial_type_id' => ['title' => E::ts('Financial Type')],
        'recurring_contribution_status_id' => ['title' => E::ts('Recurring Contribution Status')],
      ],
      'grouping' => 'rcontri-fields',
    ];

    // add aggregated contribution fields
    $this->_columns['civicrm_contribution'] = [
      'dao' => 'CRM_Contribute_DAO_Contribution',
      'fields' => [
        'total_amount_collected' => [
          'title' => E::ts('Total Amount Collected'),
        ],
        'total_count_collected' => [
          'title' => E::ts('Total Count of Collected Contributions'),
        ],
        'total_count_failed' => [
          'title' => E::ts('Total Count of Failed/Cancelled Contribution'),
        ],
        'contribution_count' => [
          'title' => E::ts('Matching Contribution Count'),
        ],
      ],
      'filters' => [
        'contribution_status_id' => [
          'title' => E::ts('Contribution Status'),
          'operatorType' => CRM_Report_Form::OP_MULTISELECT,
          'options' => $contributionStatuses,
          'type' => CRM_Utils_Type::T_INT,
        ],
        'total_amount_collected' => [
          'dbAlias' => 'total_amount_collected',
          'title'   => E::ts('Total Amount Collected'),
          'type'    => CRM_Utils_Type::T_FLOAT,
          'operatorType' => CRM_Report_Form::OP_FLOAT,
        ],
        'total_count_collected' => [
          'dbAlias' => 'total_count_collected',
          'title'   => E::ts('Total Count of Collected Contributions'),
          'type'    => CRM_Utils_Type::T_INT,
          'operatorType' => CRM_Report_Form::OP_INT,
        ],
        'total_count_failed' => [
          'dbAlias' => 'total_count_failed',
          'title'   => E::ts('Total Count of Failed/Cancelled Contribution'),
          'type'    => CRM_Utils_Type::T_INT,
          'operatorType' => CRM_Report_Form::OP_INT,
        ],
        'receive_date' => [
          'name' => 'receive_date',
          'title' => E::ts('Contribution Collection Date'),
          'operatorType' => CRM_Report_Form::OP_DATE,
          'type' => CRM_Utils_Type::T_DATE,
        ],
      ],
      'order_bys' => [
        'contribution_count' => [
          'dbAlias' => 'contribution_count',
          'title' => E::ts('Matching Contribution Count'),
        ],
        'total_amount_collected' => [
          'dbAlias' => 'total_amount_collected',
          'title' => E::ts('Total Amount Collected'),
        ],
        'total_count_collected' => [
          'dbAlias' => 'total_count_collected',
          'title' => E::ts('Total Count of Collected Contributions'),
        ],
        'total_count_failed' => [
          'dbAlias' => 'total_count_failed',
          'title' => E::ts('Total Count of Failed/Cancelled Contribution'),
        ],
      ],
    ];

    foreach ($this->_columns as &$table) {
      if (isset($table['filters'])) {
        foreach ($table['filters'] as $fName => &$fDef) {
          if (!isset($fDef['name'])) {
            $fDef['name'] = $fName;
          }
        }
      }
    }
  }

  /**
   * Override select clauses for some fields
   */
  // phpcs:ignore Generic.Metrics.CyclomaticComplexity.TooHigh
  public function _getSelectClause($fieldName, $field, $tableName) {
    // add amount from either OOFF or RCUR
    if ($fieldName === 'total_amount_collected') {
      $this->_columnHeaders['total_amount_collected']['title'] = $field['title'];
      $this->_columnHeaders['total_amount_collected']['type']  = $field['type'] ?? NULL;
      return "(SELECT/*NO_ROW_COUNT*/ SUM(total_amount)
      FROM civicrm_contribution total_amount_collected_contributions
      WHERE total_amount_collected_contributions.contribution_status_id IN (1)
        AND total_amount_collected_contributions.contribution_recur_id =
          {$this->_aliases['civicrm_contribution_recur']}.id
      ) AS total_amount_collected";
    }

    if ($fieldName === 'total_count_collected') {
      $this->_columnHeaders['total_count_collected']['title'] = $field['title'];
      $this->_columnHeaders['total_count_collected']['type']  = $field['type'] ?? NULL;
      return "(SELECT/*NO_ROW_COUNT*/ COUNT(id)
        FROM civicrm_contribution total_amount_collected_contributions
        WHERE total_amount_collected_contributions.contribution_status_id IN (1)
          AND total_amount_collected_contributions.contribution_recur_id =
            {$this->_aliases['civicrm_contribution_recur']}.id
        ) AS total_count_collected";
    }

    if ($fieldName === 'total_count_failed') {
      $this->_columnHeaders['total_count_failed']['title'] = $field['title'];
      $this->_columnHeaders['total_count_failed']['type']  = $field['type'] ?? NULL;
      return "(SELECT/*NO_ROW_COUNT*/ COUNT(id)
        FROM civicrm_contribution total_amount_collected_contributions
        WHERE total_amount_collected_contributions.contribution_status_id IN (3,4)
          AND total_amount_collected_contributions.contribution_recur_id =
            {$this->_aliases['civicrm_contribution_recur']}.id
        ) AS total_count_failed";
    }

    if ($fieldName === 'contribution_count') {
      $this->_columnHeaders['contribution_count']['title'] = $field['title'];
      $this->_columnHeaders['contribution_count']['type']  = $field['type'] ?? NULL;
      return "COUNT({$this->_aliases['civicrm_contribution']}.id) AS contribution_count";
    }

    if ($fieldName === 'cancel_reasons') {
      $this->_columnHeaders['cancel_reasons']['title'] = $field['title'];
      $this->_columnHeaders['cancel_reasons']['type']  = $field['type'] ?? NULL;
      return "GROUP_CONCAT(
          DISTINCT({$this->_aliases['civicrm_contribution']}.cancel_reason)
          SEPARATOR '||'
        ) AS cancel_reasons";
    }

    if ($fieldName === 'cycle_interval') {
      $this->_columnHeaders['cycle_interval']['title'] = $field['title'];
      $this->_columnHeaders['cycle_interval']['type']  = $field['type'] ?? NULL;
      return "CONCAT({$this->_aliases['civicrm_contribution_recur']}.frequency_interval,
        CONCAT(' ', {$this->_aliases['civicrm_contribution_recur']}.frequency_unit)) AS cycle_interval";
    }

    return parent::_getSelectClause($fieldName, $field, $tableName);
  }

  /**
   * override FROM clause
   */
  public function from() {
    $this->_from = "
      FROM civicrm_sdd_mandate {$this->_aliases['civicrm_sdd_mandate']} {$this->_aclFrom}
      INNER JOIN civicrm_contact {$this->_aliases['civicrm_contact']}
        ON {$this->_aliases['civicrm_contact']}.id =
           {$this->_aliases['civicrm_sdd_mandate']}.contact_id
      LEFT JOIN civicrm_contribution_recur {$this->_aliases['civicrm_contribution_recur']}
        ON 'civicrm_contribution_recur' = {$this->_aliases['civicrm_sdd_mandate']}.entity_table
        AND {$this->_aliases['civicrm_contribution_recur']}.id = {$this->_aliases['civicrm_sdd_mandate']}.entity_id
      LEFT JOIN civicrm_contribution {$this->_aliases['civicrm_contribution']}
        ON {$this->_aliases['civicrm_contribution_recur']}.id =
           {$this->_aliases['civicrm_contribution']}.contribution_recur_id
    ";
  }

  /**
   * Group by mandate, so the installments get accumulated
   */
  public function groupBy() {
    $this->_groupBy = " GROUP BY {$this->_aliases['civicrm_sdd_mandate']}.id";
  }

  /**
   * internal function to generate where clauses
   */
  // phpcs:ignore Generic.Metrics.CyclomaticComplexity.MaxExceeded
  protected function _getWhereClause($fieldName, $field) {
    if ($fieldName === 'cycle_interval') {
      $cycle_intervals = $this->_params["{$fieldName}_value"] ?? NULL;
      $op = $this->_params["{$fieldName}_op"] ?? NULL;
      $clause = NULL;
      if ($op !== NULL && $op !== '') {
        if (is_array($cycle_intervals)) {
          $cycle_intervals = array_map(static function($val) {
            return is_string($val) ? trim($val, "'") : $val;
          }, $cycle_intervals);
          if (in_array('12 month', $cycle_intervals, TRUE)) {
            // the database could have both: '1 year' and '12 month'...
            $cycle_intervals[] = '1 year';
          }
        }
        /** @var string|null $clause */
        $clause = $this->whereClause(
          $field,
          $op,
          $cycle_intervals,
          $this->_params["{$fieldName}_min"] ?? NULL,
          $this->_params["{$fieldName}_max"] ?? NULL
        );
      }
      if ($clause !== NULL && $clause !== '') {
        $subquery = "CONCAT({$this->_aliases['civicrm_contribution_recur']}.frequency_interval,
        CONCAT(' ', {$this->_aliases['civicrm_contribution_recur']}.frequency_unit))";
        return str_replace('cycle_interval', $subquery, $clause);
      }
      return NULL;
    }

    if ($fieldName === 'total_amount_collected') {
      $op = $this->_params["{$fieldName}_op"] ?? NULL;
      $clause = NULL;
      if ($op !== NULL && $op !== '') {
        $clause = $this->whereClause($field,
          $op,
          $this->_params["{$fieldName}_value"] ?? NULL,
          $this->_params["{$fieldName}_min"] ?? NULL,
          $this->_params["{$fieldName}_max"] ?? NULL
        );
      }
      if ($clause !== NULL && $clause !== '') {
        $subquery = "(SELECT SUM(total_amount) FROM civicrm_contribution
        WHERE contribution_recur_id={$this->_aliases['civicrm_contribution_recur']}.id
          AND contribution_status_id = 1)";
        return str_replace('total_amount_collected', $subquery, $clause);
      }
      return NULL;
    }

    if ($fieldName === 'total_count_collected') {
      $op = $this->_params["{$fieldName}_op"] ?? NULL;
      $clause = NULL;
      if ($op !== NULL && $op !== '') {
        $clause = $this->whereClause($field,
          $op,
          $this->_params["{$fieldName}_value"] ?? NULL,
          $this->_params["{$fieldName}_min"] ?? NULL,
          $this->_params["{$fieldName}_max"] ?? NULL
        );
      }
      if ($clause !== NULL && $clause !== '') {
        $subquery = "(SELECT COUNT(DISTINCT(id)) FROM civicrm_contribution
        WHERE contribution_recur_id={$this->_aliases['civicrm_contribution_recur']}.id
        AND contribution_status_id = 1)";
        return str_replace('total_count_collected', $subquery, $clause);
      }
      return NULL;
    }

    if ($fieldName === 'total_count_failed') {
      $op = $this->_params["{$fieldName}_op"] ?? NULL;
      $clause = NULL;
      if ($op !== NULL && $op !== '') {
        $clause = $this->whereClause($field,
          $op,
          $this->_params["{$fieldName}_value"] ?? NULL,
          $this->_params["{$fieldName}_min"] ?? NULL,
          $this->_params["{$fieldName}_max"] ?? NULL
        );
      }
      if ($clause !== NULL && $clause !== '') {
        $subquery = "(SELECT COUNT(DISTINCT(id)) FROM civicrm_contribution
        WHERE contribution_recur_id={$this->_aliases['civicrm_contribution_recur']}.id
          AND contribution_status_id IN (3,4))";
        return str_replace('total_count_failed', $subquery, $clause);
      }
      return NULL;
    }

    if ($fieldName === 'cancel_reasons') {
      $op = $this->_params["{$fieldName}_op"] ?? NULL;
      $clause = NULL;
      if ($op !== NULL && $op !== '') {
        $clause = $this->whereClause($field,
          $op,
          $this->_params["{$fieldName}_value"] ?? NULL,
          $this->_params["{$fieldName}_min"] ?? NULL,
          $this->_params["{$fieldName}_max"] ?? NULL
        );
      }
      if ($clause !== NULL && $clause !== '') {
        $subquery = "(SELECT
      GROUP_CONCAT(DISTINCT({$this->_aliases['civicrm_contribution']}.cancel_reason) SEPARATOR '||')
      FROM civicrm_contribution
      WHERE contribution_recur_id={$this->_aliases['civicrm_contribution_recur']}.id
        AND contribution_status_id IN (3,4))";
        return str_replace('cancel_reasons', $subquery, $clause);
      }
      return NULL;
    }

    // nothing special? process with parent implementation
    return parent::_getWhereClause($fieldName, $field);
  }

  /**
   * internal function to generate where clauses
   */
  protected function _extendWhereClause(&$clauses) {
    $clauses[] = "( {$this->_aliases['civicrm_sdd_mandate']}.type = 'RCUR' )";
  }

  /**
   * Prep data for display
   */
  // phpcs:ignore Generic.Metrics.CyclomaticComplexity.TooHigh
  public function alterDisplay(&$rows) {
    // first, let the generic code work through the data
    parent::alterDisplay($rows);

    // now, prep contribution specific data
    /** @var list<array{id: int, label: string, name: string}> $financialTypeOptions */
    $financialTypeOptions = Civi::entity('Contribution')->getOptions('financial_type_id');
    $financialTypes = array_column($financialTypeOptions, 'label', 'id');

    /** @var list<array{id: int, label: string, name: string}> $contributionPageOptions */
    $contributionPageOptions = Civi::entity('Contribution')->getOptions('contribution_page_id');
    $contributionPages = array_column($contributionPageOptions, 'label', 'id');

    /** @var list<array{id: int, label: string, name: string}> $contributionStatusOptions */
    $contributionStatusOptions = Civi::entity('Contribution')->getOptions('contribution_status_id');
    $contributionStatuses = array_column($contributionStatusOptions, 'label', 'id');

    $campaigns = CRM_Campaign_BAO_Campaign::getCampaigns();

    foreach ($rows as $rowNum => $row) {
      if ($value = $row['civicrm_contribution_recur_financial_type_id'] ?? NULL) {
        $rows[$rowNum]['civicrm_contribution_recur_financial_type_id'] = $financialTypes[$value];
      }
      if ($value = $row['civicrm_contribution_recur_contribution_status_id'] ?? NULL) {
        $rows[$rowNum]['civicrm_contribution_recur_contribution_status_id'] = $contributionStatuses[$value];
      }
      if ($value = $row['civicrm_contribution_recur_contribution_page_id'] ?? NULL) {
        $rows[$rowNum]['civicrm_contribution_recur_contribution_page_id'] = $contributionPages[$value];
      }
      if ($value = $row['civicrm_contribution_contribution_status_id'] ?? NULL) {
        $rows[$rowNum]['civicrm_contribution_contribution_status_id'] = $contributionStatuses[$value];
      }

      // alter amount
      if (array_key_exists('civicrm_contribution_recur_installment_amount', $row)) {
        $rows[$rowNum]['civicrm_contribution_recur_installment_amount'] = CRM_Utils_Money::format(
          $row['civicrm_contribution_recur_installment_amount'],
          $row['civicrm_contribution_recur_currency']
        );
      }
      if (array_key_exists('total_amount_collected', $row)) {
        $rows[$rowNum]['total_amount_collected'] = CRM_Utils_Money::format(
          $row['total_amount_collected'],
          $row['civicrm_contribution_recur_currency']
        );
      }

      // alter frequency
      if (
        array_key_exists('cycle_interval', $row) &&
        $row['cycle_interval'] !== NULL &&
        $row['cycle_interval'] !== ''
      ) {
        [$interval, $unit] = explode(' ', $row['cycle_interval']);
        $rows[$rowNum]['cycle_interval'] = CRM_Utils_SepaOptionGroupTools::getFrequencyText(
          (int) $interval,
          $unit,
          TRUE
        );
      }

      // expand concat cancel_reasons
      if (
        array_key_exists('cancel_reasons', $row) &&
        $row['cancel_reasons'] !== NULL &&
        $row['cancel_reasons'] !== ''
      ) {
        $rows[$rowNum]['cancel_reasons'] = preg_replace('#\|{2}#', "\n<br/>", $row['cancel_reasons']);
      }

      // convert campaign_id to campaign title
      if (array_key_exists('civicrm_contribution_recur_campaign_id', $row)) {
        if ($value = $row['civicrm_contribution_recur_campaign_id']) {
          $rows[$rowNum]['civicrm_contribution_recur_campaign_id'] = $campaigns[$value] ?? '';
        }
      }
    }
  }

}
