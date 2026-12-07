<?php

declare(strict_types=1);

namespace Drupal\drubricks_examples_crm\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * A line item belongs to a deal the user may edit (its lines change its value).
 */
#[Constraint(
  id: 'CrmDealItemDealEditable',
  label: new TranslatableMarkup('Line item of an editable deal', [], ['context' => 'Validation']),
  type: 'entity:crm_deal_item',
)]
final class DealItemDealEditableConstraint extends SymfonyConstraint {

  /**
   * Message when the user may not edit the deal.
   */
  public string $message = 'You cannot change the deal %deal.';

}
