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

namespace Austral\EntityTranslateBundle\Tests\Entity\Traits;

use Austral\EntityTranslateBundle\Tests\Fixtures\Page;
use Austral\EntityTranslateBundle\Tests\Fixtures\PageTranslate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PropertyAccess\Exception\NoSuchPropertyException;

/**
 * __get, __isset and __set of EntityTranslateMasterTrait: reading never creates a translation.
 */
final class EntityTranslateMasterTraitMagicTest extends TestCase
{
  public function testGetReadsTheMasterFirst(): void
  {
    self::assertSame('home', self::page('Accueil')->__get('keyname'));
  }

  public function testGetReadsTheCurrentTranslation(): void
  {
    self::assertSame('Accueil', self::page('Accueil')->__get('title'));
  }

  public function testGetWithoutTranslationReturnsNullAndCreatesNothing(): void
  {
    $page = new Page();

    self::assertNull($page->__get('title'));
    self::assertNull($page->getTranslateCurrent());
    self::assertCount(0, $page->getTranslates());
  }

  public function testGetOnUnknownFieldReturnsNull(): void
  {
    self::assertNull(self::page('Accueil')->__get('unknown'));
    self::assertNull(new Page()->__get('unknown'));
  }

  public function testIssetOnMasterAndTranslationFields(): void
  {
    $page = self::page('Accueil');

    self::assertTrue($page->__isset('keyname'));
    self::assertTrue($page->__isset('title'));
    self::assertFalse($page->__isset('unknown'));
  }

  public function testIssetWithoutTranslationAnswersFromTheTranslationClassAndCreatesNothing(): void
  {
    $page = new Page();

    self::assertTrue($page->__isset('title'));
    self::assertFalse($page->__isset('unknown'));
    self::assertNull($page->getTranslateCurrent());
    self::assertCount(0, $page->getTranslates());
  }

  public function testMagicPropertySyntaxAsUsedByTwig(): void
  {
    $page = new Page();

    self::assertTrue(isset($page->title));
    self::assertCount(0, $page->getTranslates());
  }

  public function testSetWritesTheMasterFirst(): void
  {
    $page = self::page('Accueil');
    $page->__set('keyname', 'about');

    self::assertSame('about', $page->getKeyname());
    self::assertSame('Accueil', self::currentTitle($page));
  }

  public function testSetWritesTheCurrentTranslation(): void
  {
    $page = self::page('Accueil');
    $page->__set('title', 'À propos');

    self::assertSame('À propos', self::currentTitle($page));
    self::assertCount(1, $page->getTranslates());
  }

  public function testSetWithoutTranslationCreatesIt(): void
  {
    $page = new Page();
    $page->__set('title', 'À propos');

    self::assertCount(1, $page->getTranslates());
    self::assertSame('À propos', self::currentTitle($page));
  }

  public function testSetOnUnknownFieldThrowsWithoutCreatingATranslation(): void
  {
    $page = new Page();

    try
    {
      $page->__set('unknown', 'value');
      self::fail('A LogicException was expected.');
    }
    catch (\LogicException $exception)
    {
      self::assertStringContainsString('"unknown"', $exception->getMessage());
      self::assertCount(0, $page->getTranslates());
    }
  }

  /**
   * @return iterable<string, array{string|null, string}>
   */
  public static function languagesWithoutTranslation(): iterable
  {
    yield 'language without translation' => ['de', 'no translation in the language "de"'];
    yield 'no language' => [null, 'no language is chosen'];
  }

  /**
   * The current translation is then a copy that is never saved: the value would be lost.
   *
   * @param string|null $language
   * @param string      $reason
   *
   * @return void
   */
  #[DataProvider('languagesWithoutTranslation')]
  public function testSetWithoutTranslationInTheCurrentLanguageThrows(?string $language, string $reason): void
  {
    $page = self::page('Accueil');
    $page->setCurrentLanguage($language);

    try
    {
      $page->__set('title', 'Startseite');
      self::fail('A LogicException was expected.');
    }
    catch (\LogicException $exception)
    {
      foreach (['"title"', Page::class, $reason, 'setCurrentLanguage()', 'addTranslateByLanguage()', 'createNewTranslateByLanguage()'] as $text)
      {
        self::assertStringContainsString($text, $exception->getMessage());
      }
    }
    self::assertSame('Accueil', $page->__get('title'), 'The reference translation is still read.');
    self::assertCount(1, $page->getTranslates());
    $page->__set('keyname', 'about');
    self::assertSame('about', $page->getKeyname(), 'A field of the master is always written.');
  }

  /**
   * @return void
   */
  public function testSetWithoutTranslationInTheCurrentLanguageOnUnknownFieldThrows(): void
  {
    $page = self::page('Accueil');
    $page->setCurrentLanguage('de');

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('The field "unknown" is writable neither on');

    $page->__set('unknown', 'value');
  }

  /**
   * Ways to add a translation, used after the copy of the reference one has been read.
   *
   * @return iterable<string, array{\Closure(Page): mixed}>
   */
  public static function additions(): iterable
  {
    yield 'addTranslateByLanguage()' => [static fn (Page $page): mixed => $page->addTranslateByLanguage(new PageTranslate()->setLanguage('de'))];
    yield 'addTranslates()' => [static fn (Page $page): mixed => $page->addTranslates(new PageTranslate()->setLanguage('de'))];
    yield 'setTranslateCurrent()' => [static fn (Page $page): mixed => $page->setTranslateCurrent(new PageTranslate()->setLanguage('de'))];
    yield 'createNewTranslateByLanguage()' => [static fn (Page $page): mixed => $page->createNewTranslateByLanguage()];
  }

  /**
   * @param \Closure(Page): mixed $add
   *
   * @return void
   */
  #[DataProvider('additions')]
  public function testSetWritesATranslationJustAdded(\Closure $add): void
  {
    $page = self::page('Accueil');
    $page->setCurrentLanguage('de');
    self::assertSame('Accueil', $page->__get('title'));

    $add($page);
    $page->__set('title', 'Startseite');

    $added = $page->getTranslateByLanguage('de');
    self::assertInstanceOf(PageTranslate::class, $added);
    self::assertSame('Startseite', $added->getTitle());
    $page->setCurrentLanguage('fr');
    self::assertSame('Accueil', $page->__get('title'), 'The other language does not change.');
  }

  /**
   * getTranslateForWrite(), used by the setters of an entity: the current translation, the first one is created.
   *
   * @return void
   */
  public function testTheTranslationToWrite(): void
  {
    $getTranslateForWrite = new \ReflectionMethod(Page::class, 'getTranslateForWrite');
    $page = self::page('Accueil');
    $page->setCurrentLanguage('fr');
    self::assertSame($page->getTranslateByLanguage('fr'), $getTranslateForWrite->invoke($page));

    $page = new Page();
    $page->setCurrentLanguage('de');
    $created = $getTranslateForWrite->invoke($page);
    self::assertInstanceOf(PageTranslate::class, $created);
    self::assertSame('de', $created->getLanguage());
    self::assertSame([$created], $page->getTranslates()->toArray());
    self::assertSame($created, $getTranslateForWrite->invoke($page), 'Created once.');
  }

  /**
   * @return iterable<string, array{string|null, string|null, string}>
   */
  public static function translationsNotWritable(): iterable
  {
    foreach (self::languagesWithoutTranslation() as $name => [$language, $reason])
    {
      yield $name => [$language, null, 'The translation of "'.Page::class.'" cannot be written: '];
      yield "{$name}, with the field" => [$language, 'title', 'The field "title" of "'.Page::class.'" cannot be written: '];
    }
  }

  /**
   * @param string|null $language
   * @param string|null $fieldname
   * @param string      $message
   *
   * @return void
   */
  #[DataProvider('translationsNotWritable')]
  public function testNoTranslationToWriteInTheCurrentLanguage(?string $language, ?string $fieldname, string $message): void
  {
    $page = self::page('Accueil');
    $page->setCurrentLanguage($language);

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage($message);

    new \ReflectionMethod(Page::class, 'getTranslateForWrite')->invoke($page, $fieldname);
  }

  /**
   * @return void
   */
  public function testARemovedTranslationIsNoLongerReadNorWritten(): void
  {
    $page = self::page('Accueil');
    $removed = new PageTranslate()->setLanguage('de')->setTitle('Startseite');
    $page->addTranslates($removed);
    $page->setCurrentLanguage('de');
    self::assertSame('Startseite', $page->__get('title'));

    $page->removeTranslates($removed);

    self::assertSame(['fr'], $page->getLanguages());
    self::assertSame('Accueil', $page->__get('title'), 'The reference translation.');
    $this->expectException(\LogicException::class);
    $page->__set('title', 'Lost');
  }

  /**
   * @return void
   */
  public function testAddingAnotherTranslationKeepsTheCurrentOne(): void
  {
    $page = self::page('Accueil');

    $page->addTranslates(new PageTranslate()->setLanguage('de'));
    $page->__set('title', 'Bienvenue');

    $current = $page->getTranslateByLanguage('fr');
    self::assertInstanceOf(PageTranslate::class, $current);
    self::assertSame('Bienvenue', $current->getTitle());
  }

  /**
   * @return void
   */
  public function testGetTranslateValueByKey(): void
  {
    $page = new Page();
    $translate = self::translate('Accueil');

    self::assertSame('Accueil', $page->getTranslateValueByKey($translate, 'title'));
    self::assertNull($page->getTranslateValueByKey($translate, 'unknown'));
  }

  public function testSetTranslateValueByKey(): void
  {
    $page = new Page();
    $translate = self::translate('Accueil');

    self::assertSame($page, $page->setTranslateValueByKey($translate, 'title', 'À propos'));
    self::assertSame('À propos', $translate->getTitle());

    $this->expectException(NoSuchPropertyException::class);
    $page->setTranslateValueByKey($translate, 'unknown', 'value');
  }

  private static function page(string $title): Page
  {
    $page = new Page();
    $page->setTranslateCurrent(self::translate($title));

    return $page;
  }

  private static function translate(string $title): PageTranslate
  {
    $translate = new PageTranslate();
    $translate->setId('fr-id');
    $translate->setIsCreate(false);
    $translate->setLanguage('fr');
    $translate->setTitle($title);

    return $translate;
  }

  private static function currentTitle(Page $page): ?string
  {
    $translate = $page->getTranslateCurrent();
    self::assertInstanceOf(PageTranslate::class, $translate);

    return $translate->getTitle();
  }
}
