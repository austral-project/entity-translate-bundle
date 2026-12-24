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
use Austral\EntityBundle\Event\EntityManagerEvent;

/**
 * Austral EntityManager Listener.
 *
 * @template T of object
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @final
 */
class EntityManagerListener
{
  /**
   * @param EntityManagerEvent<T> $entityManagerEvent
   *
   * @throws \Exception
   */
  public function duplicate(EntityManagerEvent $entityManagerEvent): void
  {
    if ($sourceObject = $entityManagerEvent->getSourceObject())
    {
      if (is_a($sourceObject, TranslateMasterInterface::class, true))
      {
        /** @var TranslateMasterInterface<T> $object */
        $object = $entityManagerEvent->getObject();
        $object->removeAllTranslates();

        /** @var TranslateChildInterface<T> $translate */
        foreach ($sourceObject->getTranslates() as $translate)
        {
          /** @var TranslateChildInterface<T> $duplicateTranslate */
          $duplicateTranslate = $entityManagerEvent->getEntityManager()->duplicate($translate);
          $object->addTranslateByLanguage($duplicateTranslate);

          $entityManagerEvent->getEntityManager()->update($duplicateTranslate, false);
        }
      }
    }
  }
}
