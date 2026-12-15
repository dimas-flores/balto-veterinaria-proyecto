<?php

declare(strict_types=1);

namespace Drupal\vet_api\EventSubscriber;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\path_alias\AliasManagerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/** Sends direct service node URLs to their public, readable aliases. */
final class ServiceCanonicalSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly AliasManagerInterface $aliasManager,
  ) {}

  public static function getSubscribedEvents(): array {
    return [KernelEvents::REQUEST => ['redirectService', 30]];
  }

  public function redirectService(RequestEvent $event): void {
    if (!$event->isMainRequest() || !preg_match('#^/node/([1-9][0-9]*)$#', $event->getRequest()->getPathInfo(), $matches)) {
      return;
    }
    $node = $this->entityTypeManager->getStorage('node')->load($matches[1]);
    if (!$node || $node->bundle() !== 'servicio' || !$node->access('view')) {
      return;
    }
    $path = '/node/' . $node->id();
    $alias = $this->aliasManager->getAliasByPath($path, $node->language()->getId());
    if ($alias !== $path && str_starts_with($alias, '/servicios/')) {
      $event->setResponse(new RedirectResponse($event->getRequest()->getBasePath() . $alias, 301));
    }
  }

}
