<?php
declare(strict_types=1);
namespace GalacticShrine\Ender\FrameworkBundle\Controller;

use GalacticShrine\Ender\DependencyInjection\Container;
use GalacticShrine\Ender\HttpFoundation\{Request, Response};

final readonly class ControllerInvoker
{
    /** @param ?\Closure(string, mixed): mixed $Parameters */
    public function __construct(private Container $Services, private ?\Closure $Parameters = null) {}

    public function Invoke(object $Controller, string $Action, Request $Request, array $RouteParameters = []): Response
    {
        $Call = static fn () => $Controller->$Action($Request, $RouteParameters);
        $Response = $Controller instanceof AbstractController
            ? $Controller->WithContext(new ControllerContext($this->Services, $Request, $this->Parameters), $Call)
            : $Call();
        if (!$Response instanceof Response) { throw new \LogicException('Controller actions must return an Ender Response.'); }
        return $Response;
    }
}
