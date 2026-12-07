<?php

declare(strict_types=1);

namespace Drupal\drubricks_examples_crm\Screen;

use Drupal\Core\Entity\EntityInterface;
use Drupal\drubricks_core\Screen\ScreenHandler;
use Drupal\drubricks_examples_crm\Entity\DealItem;

/**
 * Line items: parts of their deal, edited in modals on the deal.
 */
class DealItemScreen extends ScreenHandler {

  /**
   * {@inheritdoc}
   */
  public function parent(EntityInterface $entity): ?EntityInterface {
    return $entity instanceof DealItem ? $entity->get('deal')->entity : NULL;
  }

}
