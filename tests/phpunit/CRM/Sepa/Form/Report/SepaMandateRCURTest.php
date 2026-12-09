<?php
/*
 * Copyright (C) 2026 SYSTOPIA GmbH
 *
 * This program is free software: you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License as published by the Free
 * Software Foundation, either version 3 of the License, or (at your option) any
 * later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

declare(strict_types = 1);

/**
 * @covers \CRM_Sepa_Form_Report_SepaMandateRCUR
 *
 * @group headless
 */
class CRM_Sepa_Form_Report_SepaMandateRCURTest extends CRM_Sepa_TestBase {

  /**
   * Verify that _initColumns sets name attributes for all defined filters in RCUR report.
   */
  public function testInitColumnsSetsFilterNames(): void {
    $report = new CRM_Sepa_Form_Report_SepaMandateRCUR();
    $reflection = new ReflectionProperty($report, '_columns');
    $reflection->setAccessible(TRUE);
    $columns = $reflection->getValue($report);
    static::assertIsArray($columns);
    static::assertNotEmpty($columns);
    foreach ($columns as $tableName => $tableDef) {
      if (isset($tableDef['filters']) && is_array($tableDef['filters'])) {
        foreach ($tableDef['filters'] as $filterName => $filterDef) {
          static::assertArrayHasKey(
            'name',
            $filterDef,
            "Filter {$filterName} in table {$tableName} is missing name attribute."
          );
          static::assertNotEmpty($filterDef['name']);
        }
      }
    }
  }

  /**
   * Verify that CRM_Sepa_Form_Report_SepaMandateRCUR does not fail with TypeError when no filters are set.
   */
  public function testSepaMandateRCURReportWithoutFilters(): void {
    $report = new CRM_Sepa_Form_Report_SepaMandateRCUR();
    $report->setParams([]);
    $report->_aliases = [
      'civicrm_sdd_mandate' => 'civicrm_sdd_mandate',
      'civicrm_contact' => 'civicrm_contact',
      'civicrm_contribution_recur' => 'civicrm_contribution_recur',
      'civicrm_contribution' => 'civicrm_contribution',
    ];
    $report->from();
    $report->where();
    static::assertSame("WHERE ( civicrm_sdd_mandate.type = 'RCUR' )", trim($report->_where));
  }

  /**
   * Verify that cycle_interval filter in CRM_Sepa_Form_Report_SepaMandateRCUR works properly.
   */
  public function testSepaMandateRCURReportWithCycleIntervalFilter(): void {
    $report = new CRM_Sepa_Form_Report_SepaMandateRCUR();
    $report->setParams([
      'cycle_interval_value' => ['12 month'],
      'cycle_interval_op' => 'in',
    ]);
    $report->_aliases = [
      'civicrm_sdd_mandate' => 'civicrm_sdd_mandate',
      'civicrm_contact' => 'civicrm_contact',
      'civicrm_contribution_recur' => 'civicrm_contribution_recur',
      'civicrm_contribution' => 'civicrm_contribution',
    ];
    $report->from();
    $report->where();
    static::assertStringContainsString('frequency_interval', $report->_where);
    static::assertStringContainsString("'1 year'", $report->_where);
    static::assertStringContainsString("'12 month'", $report->_where);
  }

  /**
   * Verify that calculated filters produce expected subqueries in where clause.
   */
  public function testSepaMandateRCURReportWithCalculatedFilters(): void {
    $report = new CRM_Sepa_Form_Report_SepaMandateRCUR();
    $report->setParams([
      'total_amount_collected_op' => 'gte',
      'total_amount_collected_value' => 50,
      'total_count_collected_op' => 'gt',
      'total_count_collected_value' => 2,
      'total_count_failed_op' => 'eq',
      'total_count_failed_value' => 0,
      'cancel_reasons_op' => 'has',
      'cancel_reasons_value' => 'AC01',
    ]);
    $report->_aliases = [
      'civicrm_sdd_mandate' => 'civicrm_sdd_mandate',
      'civicrm_contact' => 'civicrm_contact',
      'civicrm_contribution_recur' => 'civicrm_contribution_recur',
      'civicrm_contribution' => 'civicrm_contribution',
    ];
    $report->from();
    $report->where();
    static::assertStringContainsString('SUM(total_amount)', $report->_where);
    static::assertStringContainsString('COUNT(DISTINCT(id))', $report->_where);
    static::assertStringContainsString('GROUP_CONCAT(DISTINCT(', $report->_where);
  }

  /**
   * Verify that alterDisplay handles null values without throwing TypeError in PHP 8.1+.
   */
  public function testSepaMandateRCURReportAlterDisplay(): void {
    $report = new CRM_Sepa_Form_Report_SepaMandateRCUR();
    $rows = [
      [
        'civicrm_sdd_mandate_id' => '1',
        'civicrm_sdd_mandate_reference' => 'TEST-MANDATE-1',
        'cycle_interval' => NULL,
        'cancel_reasons' => NULL,
      ],
      [
        'civicrm_sdd_mandate_id' => '2',
        'civicrm_sdd_mandate_reference' => 'TEST-MANDATE-2',
        'cycle_interval' => '1 month',
        'cancel_reasons' => 'Reason A||Reason B',
      ],
    ];
    $report->alterDisplay($rows);
    static::assertNull($rows[0]['cycle_interval']);
    static::assertNull($rows[0]['cancel_reasons']);
    static::assertSame("Reason A\n<br/>Reason B", $rows[1]['cancel_reasons']);
  }

}
