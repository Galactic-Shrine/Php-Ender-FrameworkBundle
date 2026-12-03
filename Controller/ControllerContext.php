<?php
declare(strict_types=1);
namespace GalacticShrine\Ender\FrameworkBundle\Controller;

use GalacticShrine\Ender\DependencyInjection\Container;
use GalacticShrine\Ender\HttpFoundation\Request;

/** Dependencies for one action, supplied after HTTP middlewares have enriched the request. */
final readonly class ControllerContext
{
    /** @param ?\Closure(string, mixed): mixed $Parameters */
    public function __construct(public Container $Services, public Request $Request, public ?\Closure $Parameters = null) {}
}
