<?php

declare(strict_types = 1);

use Civi\Api4\SepaMandate;

/**
 * Tests for CRM_Sepa_Page_EditMandate and templates/CRM/Sepa/Page/EditMandate.tpl.
 *
 * @group headless
 */
class CRM_Sepa_EditMandateTest extends CRM_Sepa_TestBase {

  public function tearDown(): void {
    unset($_GET['mid'], $_REQUEST['mid'], $_REQUEST['action']);
    parent::tearDown();
  }

  /**
   * Test deleting a mandate in INIT status succeeds and removes the mandate and recurring contribution.
   */
  public function testDeleteMandateWithInitStatus(): void {
    $mandate = $this->createMandate(['type' => self::MANDATE_TYPE_RCUR]);
    $mandateId = (int) $mandate['id'];
    $recurId = (int) $mandate['entity_id'];
    // Set status to INIT
    SepaMandate::update(FALSE)
      ->addWhere('id', '=', $mandateId)
      ->addValue('status', 'INIT')
      ->execute();

    $page = new CRM_Sepa_Page_EditMandate();
    $result = $this->invokeDeleteMandate($page, $mandateId);
    static::assertTrue($result);

    $mandates = SepaMandate::get(FALSE)
      ->addWhere('id', '=', $mandateId)
      ->execute();
    static::assertCount(0, $mandates);

    $recurs = $this->callAPISuccess('ContributionRecur', 'get', ['id' => $recurId]);
    static::assertSame(0, $recurs['count']);
  }

  /**
   * Test deleting a mandate in RCUR status fails and does not delete anything.
   */
  public function testDeleteMandateWithRcurStatus(): void {
    $mandate = $this->createMandate(['type' => self::MANDATE_TYPE_RCUR]);
    $mandateId = (int) $mandate['id'];
    $recurId = (int) $mandate['entity_id'];
    // Set status to RCUR
    SepaMandate::update(FALSE)
      ->addWhere('id', '=', $mandateId)
      ->addValue('status', 'RCUR')
      ->execute();

    $page = new CRM_Sepa_Page_EditMandate();
    $result = $this->invokeDeleteMandate($page, $mandateId);
    static::assertFalse($result);

    $mandates = SepaMandate::get(FALSE)
      ->addWhere('id', '=', $mandateId)
      ->execute();
    static::assertCount(1, $mandates);

    $recurs = $this->callAPISuccess('ContributionRecur', 'get', ['id' => $recurId]);
    static::assertSame(1, $recurs['count']);
  }

  /**
   * Test that CRM_Sepa_Page_EditMandate assigns $is_recur = true for recurring mandates.
   */
  public function testPageRunAssignsIsRecurForRecurringMandate(): void {
    $mandate = $this->createMandate(['type' => self::MANDATE_TYPE_RCUR]);
    $mandateId = (int) $mandate['id'];

    $_GET['mid'] = (string) $mandateId;
    $_REQUEST['mid'] = (string) $mandateId;

    $page = new CRM_Sepa_Page_EditMandate();
    $page->setEmbedded(TRUE);
    $page->run();

    static::assertTrue($page->getTemplateVars('is_recur'));
    static::assertIsBool($page->getTemplateVars('can_delete'));
  }

  /**
   * Test that CRM_Sepa_Page_EditMandate assigns $is_recur = false for one-off mandates.
   */
  public function testPageRunAssignsIsRecurFalseForOneOffMandate(): void {
    $mandate = $this->createMandate(['type' => self::MANDATE_TYPE_OOFF]);
    $mandateId = (int) $mandate['id'];

    $_GET['mid'] = (string) $mandateId;
    $_REQUEST['mid'] = (string) $mandateId;

    $page = new CRM_Sepa_Page_EditMandate();
    $page->setEmbedded(TRUE);
    $page->run();

    static::assertFalse($page->getTemplateVars('is_recur'));
  }

  /**
   * Test that EditMandate template renders Delete button for INIT status and recurring options.
   */
  public function testTemplateRendersDeleteButtonForInitStatus(): void {
    $mandate = $this->createMandate(['type' => self::MANDATE_TYPE_RCUR]);
    $mandateId = (int) $mandate['id'];
    // Set status to INIT
    SepaMandate::update(FALSE)
      ->addWhere('id', '=', $mandateId)
      ->addValue('status', 'INIT')
      ->execute();

    $_GET['mid'] = (string) $mandateId;
    $_REQUEST['mid'] = (string) $mandateId;

    $page = new CRM_Sepa_Page_EditMandate();
    $page->setEmbedded(TRUE);
    $page->run();

    $html = CRM_Core_Smarty::singleton()->fetch('CRM/Sepa/Page/EditMandate.tpl');

    static::assertStringContainsString('onclick="mandate_action_delete();"', $html);
    static::assertStringContainsString('onclick="mandate_action_end();"', $html);
    static::assertStringContainsString('onclick="mandate_action_replace();"', $html);
  }

  /**
   * Test that EditMandate template does NOT render Delete button for RCUR status.
   */
  public function testTemplateDoesNotRenderDeleteButtonForRcurStatus(): void {
    $mandate = $this->createMandate(['type' => self::MANDATE_TYPE_RCUR]);
    $mandateId = (int) $mandate['id'];
    SepaMandate::update(FALSE)
      ->addWhere('id', '=', $mandateId)
      ->addValue('status', 'RCUR')
      ->execute();

    $_GET['mid'] = (string) $mandateId;
    $_REQUEST['mid'] = (string) $mandateId;

    $page = new CRM_Sepa_Page_EditMandate();
    $page->setEmbedded(TRUE);
    $page->run();

    $html = CRM_Core_Smarty::singleton()->fetch('CRM/Sepa/Page/EditMandate.tpl');

    static::assertStringNotContainsString('onclick="mandate_action_delete();"', $html);
    static::assertStringContainsString('onclick="mandate_action_end();"', $html);
  }

  /**
   * Test that EditMandate template renders CRM.status notification on deletion.
   */
  public function testTemplateRendersCrmStatusOnDeletion(): void {
    $smarty = CRM_Core_Smarty::singleton();
    $smarty->assign('deleted_mandate', 42);

    $html = $smarty->fetch('CRM/Sepa/Page/EditMandate.tpl');

    static::assertStringContainsString('CRM.status(', $html);
    static::assertStringContainsString('Mandate 42 successfully deleted.', $html);
  }

  private function invokeDeleteMandate(CRM_Sepa_Page_EditMandate $page, int $mandateId): bool {
    $method = new ReflectionMethod($page, 'deleteMandate');
    $method->setAccessible(TRUE);
    return (bool) $method->invoke($page, $mandateId);
  }

}
