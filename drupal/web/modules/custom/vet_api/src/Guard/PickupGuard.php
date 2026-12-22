<?php

declare(strict_types=1);

namespace Drupal\vet_api\Guard;

use Drupal\Core\Entity\EntityInterface;
use Drupal\state_machine\Guard\GuardInterface;
use Drupal\state_machine\Plugin\Workflow\WorkflowInterface;
use Drupal\state_machine\Plugin\Workflow\WorkflowTransition;

final class PickupGuard implements GuardInterface {
  public function allowed(WorkflowTransition $transition, WorkflowInterface $workflow, EntityInterface $entity) {
    if ($workflow->getId() === 'balto_pickup' && $transition->getId() === 'fulfill') return $entity->isPaid();
    return TRUE;
  }
}
