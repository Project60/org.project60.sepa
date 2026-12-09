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
 * @covers \CRM_Sepa_Form_Report_SepaMandateGeneric
 *
 * @group headless
 */
class CRM_Sepa_Form_Report_SepaMandateGenericTest extends CRM_Sepa_TestBase {

  /**
   * Verify that _initColumns sets name attributes for all defined filters.
   */
  public function testInitColumnsSetsFilterNames(): void {
    $report = new CRM_Sepa_Form_Report_SepaMandateGeneric();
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
            "Filter $filterName in table $tableName is missing name attribute."
          );
          static::assertNotEmpty($filterDef['name']);
        }
      }
    }
  }

  /**
   * Verify that from() and where() generate valid clauses without filters.
   */
  public function testFromAndWhereWithoutFilters(): void {
    $report = new CRM_Sepa_Form_Report_SepaMandateGeneric();
    $report->setParams([]);
    $report->_aliases = [
      'civicrm_sdd_mandate' => 'civicrm_sdd_mandate',
      'civicrm_contact' => 'civicrm_contact',
      'civicrm_contribution_recur' => 'civicrm_contribution_recur',
      'civicrm_contribution' => 'civicrm_contribution',
    ];
    $report->from();
    $report->where();
    static::assertMatchesRegularExpression('/FROM\s+civicrm_sdd_mandate/i', $report->_from);
    static::assertMatchesRegularExpression('/JOIN\s+civicrm_contact/i', $report->_from);
  }

  /**
   * Verify date filter where clause processing.
   */
  public function testDateFilterWhereClause(): void {
    $report = new CRM_Sepa_Form_Report_SepaMandateGeneric();
    $report->setParams([
      'creation_date_relative' => 0,
      'creation_date_from' => '2026-01-01',
      'creation_date_to' => '2026-12-31',
    ]);
    $report->_aliases = [
      'civicrm_sdd_mandate' => 'civicrm_sdd_mandate',
      'civicrm_contact' => 'civicrm_contact',
      'civicrm_contribution_recur' => 'civicrm_contribution_recur',
      'civicrm_contribution' => 'civicrm_contribution',
    ];
    $report->from();
    $report->where();
    static::assertStringContainsString('creation_date', $report->_where);
    static::assertStringContainsString('20260101', $report->_where);
    static::assertStringContainsString('20261231', $report->_where);
  }

  /**
   * Verify alterDisplay handles nulls and valid values cleanly.
   */
  public function testAlterDisplay(): void {
    $report = new CRM_Sepa_Form_Report_SepaMandateGeneric();
    $rows = [
      [
        'civicrm_sdd_mandate_id' => '1',
        'civicrm_sdd_mandate_reference' => 'REF-001',
        'civicrm_sdd_mandate_amount' => '100.50',
        'civicrm_sdd_mandate_status' => 'RCUR',
        'civicrm_contact_sort_name' => 'Mustermann, Max',
        'civicrm_contact_id' => '42',
      ],
      [
        'civicrm_sdd_mandate_id' => '2',
        'civicrm_sdd_mandate_reference' => 'REF-002',
        'civicrm_sdd_mandate_amount' => NULL,
        'civicrm_sdd_mandate_status' => NULL,
        'civicrm_contact_sort_name' => NULL,
        'civicrm_contact_id' => NULL,
      ],
    ];
    $report->alterDisplay($rows);
    static::assertStringContainsString('100.50', (string) $rows[0]['civicrm_sdd_mandate_amount']);
    static::assertNull($rows[1]['civicrm_sdd_mandate_amount']);
  }

}
