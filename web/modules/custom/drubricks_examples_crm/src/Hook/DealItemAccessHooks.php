<?php

declare(strict_types=1);

namespace Drupal\drubricks_examples_crm\Hook;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\AlterableInterface;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\drubricks_core\Access\QueryAccess;

/**
 * Lists of line items show only the lines of deals the user may see.
 *
 * The deals come from a query with the deals' own access tag, so every rule
 * for deals (own / any, a site's own alters) applies to their lines too.
 */
final class DealItemAccessHooks {

  public function __construct(
    private readonly Connection $database,
    private readonly QueryAccess $queryAccess,
  ) {}

  /**
   * Implements hook_query_TAG_alter() for crm_deal_item_access.
   */
  #[Hook('query_crm_deal_item_access_alter')]
  public function queryDealItemAccessAlter(AlterableInterface $query): void {
    if (!$query instanceof SelectInterface) {
      return;
    }
    $deals = $this->database->select('crm_deal', 'crm_deal')
      ->fields('crm_deal', ['id'])
      ->addTag('crm_deal_access')
      ->addMetaData('account', $this->queryAccess->account($query))
      ->addMetaData('op', 'view');
    // Alters run when a query executes, not when it is a condition: run them.
    $deals->preExecute();
    $alias = $this->queryAccess->alias($query, 'crm_deal_item');
    $query->condition("$alias.deal", $deals, 'IN');
  }

}
