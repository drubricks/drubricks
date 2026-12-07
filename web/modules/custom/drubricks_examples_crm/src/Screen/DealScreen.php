<?php

declare(strict_types=1);

namespace Drupal\drubricks_examples_crm\Screen;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\Url;
use Drupal\drubricks_core\Entity\ColorTokens;
use Drupal\drubricks_core\Screen\ScreenHandler;
use Drupal\drubricks_examples_crm\Entity\Company;
use Drupal\drubricks_examples_crm\Entity\Contact;
use Drupal\drubricks_examples_crm\Entity\Deal;

/**
 * Deals: value, company and stage pill in the list; stage progress view.
 */
class DealScreen extends ScreenHandler {

  use CrmScreenTrait;

  /**
   * {@inheritdoc}
   */
  protected function sort(QueryInterface $query): void {
    $query->sort('close_date')->sort('name');
  }

  /**
   * {@inheritdoc}
   */
  public function table(): array {
    return ['view' => 'crm_deal_table'];
  }

  /**
   * {@inheritdoc}
   */
  public function chart(): array {
    return ['view' => 'crm_deal_chart'];
  }

  /**
   * {@inheritdoc}
   */
  public function board(): array {
    $lanes = [];
    foreach (Deal::stages() as $stage => $label) {
      $lanes[$stage] = [(string) $label, Deal::STAGE_COLORS[$stage]];
    }
    return [
      'field' => 'stage',
      'lanes' => $lanes,
      'sum' => 'value',
      'exits' => ['lost'],
      'default' => TRUE,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function card(EntityInterface $entity): array {
    $card = parent::card($entity);
    if ($entity instanceof Deal) {
      $card['subtitle'] = $this->referenceLabel($entity, 'company');
      $close = $this->fieldDate($entity, 'close_date');
      $card['meta'] = number_format((float) $entity->get('value')->value, 0, '.', ' ') . ($close ? ' · ' . $close : '');
    }
    return $card;
  }

  /**
   * {@inheritdoc}
   */
  public function rows(array $entities, ?EntityInterface $active): array {
    // Referenced records of the whole page in one query each, not per row.
    $this->preloadReferences($entities, 'company');
    return parent::rows($entities, $active);
  }

  /**
   * {@inheritdoc}
   */
  public function row(EntityInterface $entity): array {
    $row = parent::row($entity);
    if ($entity instanceof Deal) {
      $color = Deal::STAGE_COLORS[$entity->getStage()] ?? 'gray';
      $row['color'] = $color;
      $row['meta'] = number_format((float) $entity->get('value')->value, 0, '.', ' ');
      $row['subtitle'] = $this->referenceLabel($entity, 'company');
      $close = $entity->get('close_date')->value;
      $row['pill'] = ['label' => (string) (Deal::stages()[$entity->getStage()] ?? ''), 'color' => $color];
      $row['text'] = $close ? (string) $this->t('closes @date', ['@date' => $this->dayLabel($close, 'j M Y')]) : '';
    }
    return $row;
  }

  /**
   * {@inheritdoc}
   */
  protected function view(EntityInterface $entity, bool $compact): array {
    if (!$entity instanceof Deal) {
      return parent::detail($entity);
    }
    $stage = $entity->getStage();
    // Fields hidden in Manage display are hidden here too.
    $company = $this->shows($entity, 'company') ? $this->referenced($entity, 'company') : NULL;
    $company = $company instanceof Company ? $company : NULL;
    $contact = $this->shows($entity, 'contact') ? $this->referenced($entity, 'contact') : NULL;
    $contact = $contact instanceof Contact ? $contact : NULL;
    $close = $this->shows($entity, 'close_date') ? (string) $entity->get('close_date')->value : '';
    $show_value = $this->shows($entity, 'value');
    $show_stage = $this->shows($entity, 'stage');
    $owner = $entity->getOwnerId() ? $entity->getOwner() : NULL;
    $late = $close && !$entity->isClosed() && $this->isPast($close);
    return [
      '#theme' => 'crm_deal_detail',
      '#compact' => $compact,
      '#title' => (string) $entity->label(),
      '#value' => $show_value ? self::money((float) $entity->get('value')->value) : '',
      '#stage' => $show_stage ? [
        'label' => (string) (Deal::stages()[$stage] ?? $stage),
        'color' => Deal::STAGE_COLORS[$stage] ?? 'gray',
      ] : NULL,
      '#stages' => $show_stage ? $this->stagePath($entity) : [],
      '#company' => $this->miniItem($company, implode(' · ', array_filter([
        (string) $company?->get('industry')->value,
        (string) $company?->get('city')->value,
      ])), $company?->getColor()),
      '#contact' => $contact ? [
        'name' => (string) $contact->label(),
        'color' => $contact->getColor() ?? ColorTokens::forName((string) $contact->label()),
        'subtitle' => (string) $contact->get('job_title')->value,
        'link' => $this->recordLink($contact),
      ] : NULL,
      '#facts' => $this->visibleFacts($entity, [
        ['field' => 'value', 'label' => $this->t('Value'), 'value' => self::money((float) $entity->get('value')->value)],
        [
          'field' => 'close_date',
          'label' => $this->t('Close date'),
          'value' => $close ? $this->dayLabel($close, 'j M Y') : '—',
          'late' => $late,
          'icon' => 'calendar',
        ],
        [
          'field' => 'uid',
          'label' => $this->t('Owner'),
          'value' => $owner?->getDisplayName() ?? '—',
          'avatar' => $owner?->getDisplayName(),
        ],
      ]),
      // Fields added in Manage fields (and others it does not place).
      '#fields' => $this->displayFields($entity, [
        'value',
        'stage',
        'company',
        'contact',
        'close_date',
        'uid',
        'documents',
      ]),
      // With the formatter of Manage display (core's file links, kit attachments).
      '#documents' => $this->shows($entity, 'documents') && !$entity->get('documents')->isEmpty()
        ? $entity->get('documents')->view($this->display($entity)->getComponent('documents'))
        : [],
      '#lines' => $this->lineItems($entity),
      '#feed' => $this->timeline([], [$entity]),
      '#cache' => ['max-age' => $this->untilMidnight(), 'tags' => ['crm_deal_item_list']],
    ];
  }

  /**
   * The deal's line items, their totals and the "add" link, or NULL.
   *
   * @return array{rows: list<array<string, mixed>>, totals: list<array{label: string, value: string, total?: bool}>, add: array}|null
   *   NULL when the user sees no line and may not add one.
   */
  private function lineItems(Deal $deal): ?array {
    $rows = [];
    $subtotal = 0.0;
    $total = 0.0;
    foreach ($deal->lines() as $line) {
      if (!$line->access('view')) {
        continue;
      }
      $subtotal += $line->subtotal();
      $total += $line->total();
      $discount = (float) $line->get('discount')->value;
      $rows[] = [
        'name' => (string) $line->label(),
        'quantity' => self::decimal((float) $line->get('quantity')->value),
        'price' => self::money((float) $line->get('unit_price')->value),
        'discount' => $discount > 0 ? self::decimal($discount) . ' %' : '',
        'total' => self::money($line->total()),
        'edit' => $line->access('update') ? $this->modalLink($line->toUrl('edit-form'), (string) $this->t('Edit @label', ['@label' => $line->label()])) : [],
        'delete' => $line->access('delete') ? $this->modalLink($line->toUrl('delete-form'), (string) $this->t('Delete @label?', ['@label' => $line->label()])) : [],
      ];
    }
    $add = $deal->access('update')
      ? $this->modalLink(Url::fromRoute('entity.crm_deal_item.add_form', [], ['query' => ['deal' => $deal->id()]]), (string) $this->t('New line item'))
      : [];
    if (!$rows && !$add) {
      return NULL;
    }
    $totals = [['label' => (string) $this->t('Subtotal'), 'value' => self::money($subtotal)]];
    if ($subtotal - $total > 0.005) {
      $totals[] = ['label' => (string) $this->t('Discounts'), 'value' => '−' . self::money($subtotal - $total)];
    }
    $totals[] = ['label' => (string) $this->t('Total'), 'value' => self::money($total), 'total' => TRUE];
    return ['rows' => $rows, 'totals' => $rows ? $totals : [], 'add' => $add];
  }

  /**
   * A quantity or a percentage without trailing zeros (2.5, 10).
   */
  private static function decimal(float $value): string {
    return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
  }

}
