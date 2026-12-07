<?php

declare(strict_types=1);

namespace Drupal\drubricks_examples_crm\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\drubricks_core\Entity\DrubricksEntityBase;
use Drupal\drubricks_core\Form\DrubricksDeleteForm;
use Drupal\drubricks_core\Form\DrubricksEntityForm;
use Drupal\drubricks_core\Routing\DrubricksRouteProvider;
use Drupal\drubricks_core\Views\DrubricksViewsData;
use Drupal\drubricks_examples_crm\Access\DealItemAccessControlHandler;
use Drupal\drubricks_examples_crm\Screen\DealItemScreen;

/**
 * A line of a deal: a product or service, its quantity and price.
 *
 * A part of its deal (DealItemScreen::parent()): added, edited and deleted in
 * modals on the deal, with the deal's access. The deal's value is the sum of
 * its lines.
 */
#[ContentEntityType(
  id: 'crm_deal_item',
  label: new TranslatableMarkup('Line item'),
  label_collection: new TranslatableMarkup('Line items'),
  label_singular: new TranslatableMarkup('line item'),
  label_plural: new TranslatableMarkup('line items'),
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'name',
    'owner' => 'uid',
    'published' => 'status',
    'revision' => 'revision_id',
  ],
  revision_metadata_keys: [
    'revision_user' => 'revision_user',
    'revision_created' => 'revision_created',
    'revision_log_message' => 'revision_log_message',
  ],
  handlers: [
    'access' => DealItemAccessControlHandler::class,
    'views_data' => DrubricksViewsData::class,
    'drubricks_screen' => DealItemScreen::class,
    'form' => [
      'add' => DrubricksEntityForm::class,
      'edit' => DrubricksEntityForm::class,
      'delete' => DrubricksDeleteForm::class,
    ],
    'route_provider' => ['html' => DrubricksRouteProvider::class],
  ],
  links: [
    'collection' => '/apps/crm/deal-items',
    'add-form' => '/apps/crm/deal-items/add',
    'canonical' => '/apps/crm/deal-items/{crm_deal_item}',
    'edit-form' => '/apps/crm/deal-items/{crm_deal_item}/edit',
    'delete-form' => '/apps/crm/deal-items/{crm_deal_item}/delete',
  ],
  field_ui_base_route: 'entity.crm_deal_item.settings',
  admin_permission: 'administer crm',
  // Who sees a line depends on its deal (DealItemAccessHooks).
  list_cache_tags: ['crm_deal_item_list', 'crm_deal_list'],
  base_table: 'crm_deal_item',
  revision_table: 'crm_deal_item_revision',
  label_count: [
    'singular' => '@count line item',
    'plural' => '@count line items',
  ],
  constraints: [
    'CrmDealItemDealEditable' => [],
  ],
)]
class DealItem extends DrubricksEntityBase {

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    if ($fields['name'] instanceof BaseFieldDefinition) {
      $fields['name']->setLabel(new TranslatableMarkup('Product or service'));
    }
    $fields['deal'] = BaseFieldDefinition::create('entity_reference')
      ->setRevisionable(TRUE)
      ->setLabel(new TranslatableMarkup('Deal'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'crm_deal')
      ->setDisplayOptions('form', ['type' => 'entity_reference_autocomplete', 'weight' => -20])
      ->setDisplayOptions('view', ['type' => 'entity_reference_label', 'label' => 'inline', 'weight' => 0])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);
    $fields['quantity'] = BaseFieldDefinition::create('decimal')
      ->setRevisionable(TRUE)
      ->setLabel(new TranslatableMarkup('Quantity'))
      ->setRequired(TRUE)
      ->setDefaultValue(1)
      ->setSetting('precision', 10)
      ->setSetting('scale', 2)
      ->setSetting('min', 0)
      ->setDisplayOptions('form', ['weight' => 1])
      ->setDisplayOptions('view', ['type' => 'number_decimal', 'label' => 'inline', 'weight' => 1])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);
    $fields['unit_price'] = BaseFieldDefinition::create('decimal')
      ->setRevisionable(TRUE)
      ->setLabel(new TranslatableMarkup('Unit price'))
      ->setRequired(TRUE)
      ->setSetting('precision', 12)
      ->setSetting('scale', 2)
      ->setSetting('min', 0)
      ->setDisplayOptions('form', ['weight' => 2])
      ->setDisplayOptions('view', ['type' => 'number_decimal', 'label' => 'inline', 'weight' => 2])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);
    $fields['discount'] = BaseFieldDefinition::create('decimal')
      ->setRevisionable(TRUE)
      ->setLabel(new TranslatableMarkup('Discount (%)'))
      ->setDefaultValue(0)
      ->setSetting('precision', 5)
      ->setSetting('scale', 2)
      ->setSetting('min', 0)
      ->setSetting('max', 100)
      ->setDisplayOptions('form', ['weight' => 3])
      ->setDisplayOptions('view', ['type' => 'number_decimal', 'label' => 'inline', 'weight' => 3])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);
    return $fields;
  }

  /**
   * Quantity × unit price, before the discount.
   */
  public function subtotal(): float {
    return (float) $this->get('quantity')->value * (float) $this->get('unit_price')->value;
  }

  /**
   * The line's amount after its discount.
   */
  public function total(): float {
    return round($this->subtotal() * (1 - (float) $this->get('discount')->value / 100), 2);
  }

  /**
   * {@inheritdoc}
   */
  public function postSave(EntityStorageInterface $storage, $update = TRUE): void {
    parent::postSave($storage, $update);
    $this->updateDeals([$this->get('deal')->target_id, $update ? $this->getOriginal()?->get('deal')->target_id : NULL]);
  }

  /**
   * {@inheritdoc}
   */
  public static function postDelete(EntityStorageInterface $storage, array $entities): void {
    parent::postDelete($storage, $entities);
    foreach ($entities as $item) {
      if ($item instanceof self) {
        $item->updateDeals([$item->get('deal')->target_id]);
      }
    }
  }

  /**
   * Saves the deals whose lines changed: their value is the sum of the lines.
   *
   * @param array<int|string|null> $ids
   *   Deal IDs (the current and, after a move, the previous deal).
   */
  private function updateDeals(array $ids): void {
    foreach (Deal::loadMultiple(array_filter(array_unique($ids))) as $deal) {
      $deal->save();
    }
  }

}
