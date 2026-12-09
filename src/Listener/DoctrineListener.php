<?php

/*
 * This file is part of the Austral EntityTranslate Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\EntityTranslateBundle\Listener;

use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostLoadEventArgs;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Austral Doctrine Listener.
 *
 * Sets the current language of a translated entity when it is loaded, and removes a translated entity whose last
 * translation is removed (onFlush).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @final
 */
class DoctrineListener
{
  /**
   * @var RequestStack|null
   */
  protected ?RequestStack $requestStack = null;

  /**
   * @param RequestStack $requestStack
   */
  public function setRequestStack(RequestStack $requestStack): void
  {
    $this->requestStack = $requestStack;
  }

  /**
   * The request is read when an entity is loaded, not when the listener is created:
   * the current request can change during the life of the service (sub-requests, long-running workers).
   *
   * @return string|null
   */
  public function getCurrentLanguage(): ?string
  {
    if (!$request = $this->requestStack?->getCurrentRequest())
    {
      return null;
    }
    foreach ([$request->attributes->get('language'), $request->attributes->get('_locale'), $request->getLocale()] as $language)
    {
      if (is_string($language) && '' !== $language)
      {
        return $language;
      }
    }

    return null;
  }

  /**
   * @param PostLoadEventArgs $args
   */
  public function postLoad(PostLoadEventArgs $args): void
  {
    $object = $args->getObject();
    if ($object instanceof TranslateMasterInterface)
    {
      if ($lang = $this->getCurrentLanguage())
      {
        $object->setCurrentLanguage($lang);
      }
    }
  }

  /**
   * onFlush
   * A translation removed when it is the last one of its entity removes the entity: an entity without any language
   * has no meaning. A translation removed while others remain, or the removal of the entity itself (its translations
   * removed with it), changes nothing else.
   *
   * @param OnFlushEventArgs $args
   *
   * @return void
   */
  public function onFlush(OnFlushEventArgs $args): void
  {
    $entityManager = $args->getObjectManager();
    $unitOfWork = $entityManager->getUnitOfWork();
    $removed = $unitOfWork->getScheduledEntityDeletions();
    foreach ($removed as $translate)
    {
      if (!$translate instanceof TranslateChildInterface)
      {
        continue;
      }
      $master = $translate->getMaster();
      if ($unitOfWork->isScheduledForDelete($master) || !$entityManager->contains($master))
      {
        continue;
      }
      $remaining = $master->getTranslates()->filter(static fn (TranslateChildInterface $other): bool => !\in_array($other, $removed, true));
      if ($remaining->isEmpty())
      {
        $entityManager->remove($master);
      }
    }
  }
}
