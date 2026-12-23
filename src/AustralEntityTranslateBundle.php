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

namespace Austral\EntityTranslateBundle;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Austral EntityTranslate Bundle.
 *
 * Its resources follow the structure recommended by Symfony, at the root of the package: config/.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class AustralEntityTranslateBundle extends Bundle
{
  /**
   * @param ContainerBuilder $container
   */
  public function build(ContainerBuilder $container): void
  {
    parent::build($container);
  }

  /**
   * {@inheritDoc}
   */
  public function getPath(): string
  {
    // Modern structure: config/ is at the root of the bundle
    return \dirname(__DIR__);
  }
}
