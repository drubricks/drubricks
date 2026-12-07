<?php

declare(strict_types=1);

namespace Drupal\drubricks_examples_crm\Plugin\Validation\Constraint;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\drubricks_examples_crm\Entity\Deal;
use Drupal\drubricks_examples_crm\Entity\DealItem;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates the CrmDealItemDealEditable constraint.
 */
final class DealItemDealEditableConstraintValidator extends ConstraintValidator implements ContainerInjectionInterface {

  public function __construct(
    private readonly AccountInterface $currentUser,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self($container->get('current_user'));
  }

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    if (!$value instanceof DealItem || !$constraint instanceof DealItemDealEditableConstraint) {
      return;
    }
    $deal = $value->get('deal')->entity;
    if ($deal instanceof Deal && !$deal->access('update', $this->currentUser)) {
      $this->context->buildViolation($constraint->message, ['%deal' => $deal->label()])->atPath('deal')->addViolation();
    }
  }

}
