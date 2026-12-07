<?php

declare(strict_types=1);

namespace Drupal\drubricks_examples_crm\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\drubricks_core\Access\DrubricksAccessControlHandler;
use Drupal\drubricks_examples_crm\Entity\Deal;
use Drupal\drubricks_examples_crm\Entity\DealItem;

/**
 * A line item follows its deal: seen with the deal, changed with the deal.
 *
 * The line's own permissions AND the deal's access: "view" needs the deal's
 * "view", "update" / "delete" the deal's "update" (a line changes the deal's
 * value). Lists follow by DealItemAccessHooks, new lines by the constraint
 * CrmDealItemDealEditable.
 */
final class DealItemAccessControlHandler extends DrubricksAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResultInterface {
    $permissions = parent::checkAccess($entity, $operation, $account);
    if (!$entity instanceof DealItem) {
      return $permissions;
    }
    $deal = $entity->get('deal')->entity;
    $deal_access = $deal instanceof Deal
      ? $deal->access($operation === 'view' || $operation === 'view label' ? 'view' : 'update', $account, TRUE)
      : AccessResult::forbidden()->addCacheableDependency($entity);
    return $permissions->andIf($deal_access);
  }

}
