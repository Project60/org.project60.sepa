<?php

declare(strict_types = 1);

use Civi\Api4\SepaMandate;

/**
 * Tests for CRM_Sepa_Logic_Batching.
 *
 * @covers \CRM_Sepa_Logic_Batching
 * @group headless
 */
class CRM_Sepa_Logic_BatchingTest extends CRM_Sepa_TestBase {

  /**
   * Test that getNextExecutionDate returns NULL when start_date is missing or empty.
   */
  public function testGetNextExecutionDateWithEmptyStartDate(): void {
    static::assertNull(CRM_Sepa_Logic_Batching::getNextExecutionDate([], time()));
    static::assertNull(CRM_Sepa_Logic_Batching::getNextExecutionDate(['start_date' => ''], time()));
  }

  /**
   * Test that getNextExecutionDate applies fallbacks for missing cycle_day, interval and unit
   */
  public function testGetNextExecutionDateDefault(): void {
    $result = CRM_Sepa_Logic_Batching::getNextExecutionDate(
      ['start_date' => '2026-06-01'],
      strtotime('2026-06-15')
    );
    static::assertNotNull($result);
    static::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $result);
  }

  /**
   * Test that getCycleDay handles recurring contributions without a mandate
   */
  public function testGetCycleDayWithoutMandate(): void {
    $contactId = $this->createContact();
    $recur = $this->callAPISuccess('ContributionRecur', 'create', [
      'contact_id' => $contactId,
      'amount' => 50,
      'currency' => 'EUR',
      'frequency_unit' => 'year',
      'frequency_interval' => 1,
      'cycle_day' => 15,
      'start_date' => '2026-01-01',
      'payment_instrument_id' => self::PAYMENT_INSTRUMENT_RCUR,
    ]);
    $recurId = (int) $recur['id'];

    $mandates = SepaMandate::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_contribution_recur')
      ->addWhere('entity_id', '=', $recurId)
      ->execute();
    static::assertCount(0, $mandates);

    $recurEntity = $this->callAPISuccess('ContributionRecur', 'getsingle', ['id' => $recurId]);
    $result = CRM_Sepa_Logic_Batching::getCycleDay($recurEntity, (int) $this->testCreditorId);
    static::assertIsString($result);
    static::assertNotEmpty($result);
  }

  /**
   * Test getCycleDay for an active RCUR mandate without first execution date.
   */
  public function testGetCycleDayWithRcurMandate(): void {
    $mandate = $this->createMandate([
      'type' => self::MANDATE_TYPE_RCUR,
      'frequency_unit' => 'year',
      'frequency_interval' => 1,
    ]);
    $mandateId = (int) $mandate['id'];
    SepaMandate::update(FALSE)
      ->addWhere('id', '=', $mandateId)
      ->addValue('status', 'RCUR')
      ->execute();

    $recurId = (int) $mandate['entity_id'];
    $recur = $this->callAPISuccess('ContributionRecur', 'getsingle', ['id' => $recurId]);
    $result = CRM_Sepa_Logic_Batching::getCycleDay($recur, (int) $this->testCreditorId);
    static::assertIsString($result);
    static::assertNotEmpty($result);
  }

  /**
   * Test getCycleDay for an INIT/FRST mandate using notice days.
   */
  public function testGetCycleDayWithInitStatus(): void {
    $mandate = $this->createMandate([
      'type' => self::MANDATE_TYPE_RCUR,
      'frequency_unit' => 'year',
      'frequency_interval' => 1,
    ]);
    $mandateId = (int) $mandate['id'];
    SepaMandate::update(FALSE)
      ->addWhere('id', '=', $mandateId)
      ->addValue('status', 'INIT')
      ->execute();

    $mandateRecord = SepaMandate::get(FALSE)
      ->addWhere('id', '=', $mandateId)
      ->execute()
      ->single();
    static::assertSame('INIT', $mandateRecord['status']);

    $recurId = (int) $mandate['entity_id'];
    $recur = $this->callAPISuccess('ContributionRecur', 'getsingle', ['id' => $recurId]);
    $result = CRM_Sepa_Logic_Batching::getCycleDay($recur, (int) $this->testCreditorId);
    static::assertIsString($result);
    static::assertNotEmpty($result);
  }

  /**
   * Test getCycleDay for monthly contribution recurrences.
   */
  public function testGetCycleDayWithMonthlyRecurrence(): void {
    $contactId = $this->createContact();
    $recur = $this->callAPISuccess('ContributionRecur', 'create', [
      'contact_id' => $contactId,
      'amount' => 120,
      'currency' => 'EUR',
      'frequency_unit' => 'month',
      'frequency_interval' => 1,
      'cycle_day' => 15,
      'start_date' => '2026-03-01',
      'payment_instrument_id' => self::PAYMENT_INSTRUMENT_RCUR,
    ]);
    $recurEntity = $this->callAPISuccess('ContributionRecur', 'getsingle', ['id' => $recur['id']]);

    $result = CRM_Sepa_Logic_Batching::getCycleDay($recurEntity, (int) $this->testCreditorId);
    static::assertIsString($result);
    static::assertStringContainsString('15', $result);
  }

}
