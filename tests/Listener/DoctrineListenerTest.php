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

namespace Austral\EntityTranslateBundle\Tests\Listener;

use Austral\EntityTranslateBundle\Listener\DoctrineListener;
use Austral\EntityTranslateBundle\Tests\Fixtures\Page;
use Austral\EntityTranslateBundle\Tests\Fixtures\PageTranslate;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostLoadEventArgs;
use Doctrine\ORM\UnitOfWork;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class DoctrineListenerTest extends TestCase
{
  public function testNoRequestLeavesTheLanguageUnchanged(): void
  {
    $listener = new DoctrineListener();
    $listener->setRequestStack(new RequestStack());
    $page = new Page();

    $listener->postLoad($this->args($page));

    self::assertNull($listener->getCurrentLanguage());
    self::assertNull($page->getLanguageCurrent());
  }

  public function testLanguageAttributeComesFirst(): void
  {
    $request = new Request(attributes: ['language' => 'en', '_locale' => 'de']);
    $request->setLocale('fr');
    $page = new Page();

    $this->listener($request)->postLoad($this->args($page));

    self::assertSame('en', $page->getLanguageCurrent());
  }

  public function testLocaleAttributeThenRequestLocale(): void
  {
    $withAttribute = new Request(attributes: ['_locale' => 'de']);
    $withLocale = new Request();
    $withLocale->setLocale('fr');

    self::assertSame('de', $this->listener($withAttribute)->getCurrentLanguage());
    self::assertSame('fr', $this->listener($withLocale)->getCurrentLanguage());
  }

  public function testTheCurrentRequestIsReadWhenTheEntityIsLoaded(): void
  {
    $requestStack = new RequestStack();
    $listener = new DoctrineListener();
    $listener->setRequestStack($requestStack);

    $requestStack->push(new Request(attributes: ['language' => 'en']));

    self::assertSame('en', $listener->getCurrentLanguage());
  }

  public function testOtherEntitiesAreIgnored(): void
  {
    $translate = new PageTranslate();

    $this->listener(new Request(attributes: ['language' => 'en']))->postLoad($this->args($translate));

    self::assertNull($translate->getLanguage());
  }

  public function testTheLastTranslationRemovedRemovesTheEntity(): void
  {
    [$page, $french] = $this->page('fr');
    $page->removeTranslates($french);

    $this->flush([$french], removed: [$page]);
  }

  public function testTheLastTranslationRemovedStillInTheCollectionRemovesTheEntity(): void
  {
    [$page, $french] = $this->page('fr');

    $this->flush([$french], removed: [$page]);
  }

  public function testAllTheTranslationsRemovedTogetherRemoveTheEntityOnce(): void
  {
    [$page, $french, $english] = $this->page('fr', 'en');

    $this->flush([$french, $english], removed: [$page]);
  }

  public function testATranslationRemovedWhileOthersRemainKeepsTheEntity(): void
  {
    [, $french] = $this->page('fr', 'en');

    $this->flush([$french], removed: []);
  }

  public function testTheEntityRemovedWithItsTranslationsIsNotRemovedAgain(): void
  {
    [$page, $french] = $this->page('fr');

    $this->flush([$page, $french], removed: [], alreadyRemoved: [$page]);
  }

  public function testAnEntityThatIsNotManagedIsNotRemoved(): void
  {
    [$page, $french] = $this->page('fr');

    $this->flush([$french], removed: [], managed: false);
  }

  /**
   * page
   * A page with a translation for each language, the page first.
   *
   * @param string ...$languages
   *
   * @return list<Page|PageTranslate>
   */
  private function page(string ...$languages): array
  {
    $page = new Page();
    $translates = [];
    foreach ($languages as $language)
    {
      $translate = new PageTranslate();
      $translate->setLanguage($language);
      $page->addTranslates($translate);
      $translates[] = $translate;
    }

    return [$page, ...$translates];
  }

  /**
   * flush
   * Calls onFlush with the entities scheduled for deletion and checks the entities removed by the listener.
   *
   * @param list<object> $scheduled      entities scheduled for deletion before onFlush
   * @param list<object> $removed        entities the listener must remove
   * @param list<object> $alreadyRemoved entities already scheduled for deletion (isScheduledForDelete)
   * @param bool         $managed        the entities are managed by the entity manager
   *
   * @return void
   */
  private function flush(array $scheduled, array $removed, array $alreadyRemoved = [], bool $managed = true): void
  {
    $unitOfWork = $this->createMock(UnitOfWork::class);
    $unitOfWork->method('getScheduledEntityDeletions')->willReturn($scheduled);
    /** @var list<object> $removedNow entities removed by the listener, filled by the mock of remove() */
    $removedNow = [];
    $unitOfWork->method('isScheduledForDelete')->willReturnCallback(static function (object $entity) use ($alreadyRemoved, &$removedNow): bool {
      return \in_array($entity, $alreadyRemoved, true) || \in_array($entity, $removedNow, true);
    });
    $entityManager = $this->createMock(EntityManagerInterface::class);
    $entityManager->method('getUnitOfWork')->willReturn($unitOfWork);
    $entityManager->method('contains')->willReturn($managed);
    $entityManager->expects(self::exactly(\count($removed)))->method('remove')->willReturnCallback(static function (object $entity) use (&$removedNow): void {
      $removedNow[] = $entity;
    });

    new DoctrineListener()->onFlush(new OnFlushEventArgs($entityManager));

    self::assertSame($removed, $removedNow);
  }

  private function listener(Request $request): DoctrineListener
  {
    $requestStack = new RequestStack();
    $requestStack->push($request);
    $listener = new DoctrineListener();
    $listener->setRequestStack($requestStack);

    return $listener;
  }

  private function args(object $object): PostLoadEventArgs
  {
    return new PostLoadEventArgs($object, $this->createStub(EntityManagerInterface::class));
  }
}
