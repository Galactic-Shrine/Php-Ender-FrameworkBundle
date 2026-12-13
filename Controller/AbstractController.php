<?php
declare(strict_types=1);
namespace GalacticShrine\Ender\FrameworkBundle\Controller;

use GalacticShrine\Translation\Contracts\ExceptionMessages;
use GalacticShrine\Ender\Csrf\CsrfTokenManager;
use GalacticShrine\Ender\HttpFoundation\{HttpException, JsonResponse, RedirectResponse, Request, Response};
use GalacticShrine\Ender\Routing\Router;
use GalacticShrine\Ender\Security\Authorization\AuthorizationChecker;
use GalacticShrine\Ender\Security\Principal;
use GalacticShrine\Ender\Session\Flash\FlashBag;
use GalacticShrine\Ender\Session\Session;
use GalacticShrine\Ender\Template\TemplateRenderer;

/** Optional HTTP helpers. Business dependencies remain explicit constructor arguments. */
abstract class AbstractController
{
    private ?ControllerContext $Context = null;
    private bool $SessionUsed = false;

    /** @internal Invoker scope; always restores the preceding context, including on exceptions. */
    final public function WithContext(ControllerContext $Context, \Closure $Action): mixed
    {
        $Previous = $this->Context;
        $PreviousSessionUsed = $this->SessionUsed;
        $this->Context = $Context;
        $this->SessionUsed = false;
        try {
            $Result = $Action();
            return $this->SessionUsed && $Result instanceof Response ? $Result->WithHeader('cache-control', 'private, no-store') : $Result;
        } finally { $this->Context = $Previous; $this->SessionUsed = $PreviousSessionUsed; }
    }

    protected function GetRequest(): Request { return $this->Context()->Request; }

    protected function GetSession(): Session
    {
        $Session = $this->GetRequest()->Attribute(Session::class);
        if (!$Session instanceof Session) {
            throw ExceptionMessages::Attach(
                new \LogicException('This action requires SessionMiddleware and a configured session storage.'),
                'ender.controller.session_unavailable',
            );
        }
        $this->SessionUsed = true;
        return $Session;
    }

    protected function AddFlash(string $Type, mixed $Message): void { (new FlashBag($this->GetSession()))->Add($Type, $Message); }
    protected function GetFlashes(?string $Type = null): array { return (new FlashBag($this->GetSession()))->Get($Type); }
    protected function PeekFlashes(?string $Type = null): array { return (new FlashBag($this->GetSession()))->Peek($Type); }

    protected function GenerateUrl(string $Route, array $Parameters = []): string
    {
        return $this->Service(Router::class)->Generate($Route, $Parameters);
    }

    protected function Redirect(string $Url, int $StatusCode = 302, array $Headers = []): RedirectResponse
    {
        return new RedirectResponse($Url, $StatusCode, $Headers);
    }

    protected function RedirectToRoute(string $Route, array $Parameters = [], int $StatusCode = 302, array $Headers = []): RedirectResponse
    {
        return $this->Redirect($this->GenerateUrl($Route, $Parameters), $StatusCode, $Headers);
    }

    protected function RenderView(string $Template, array $Parameters = []): string
    {
        return $this->Service(TemplateRenderer::class)->Render($Template, $Parameters);
    }

    protected function Render(string $Template, array $Parameters = [], ?Response $Response = null): Response
    {
        $Response = $Response === null ? new Response('', 200, []) : clone $Response;
        $Response->Content = $this->RenderView($Template, $Parameters);
        // Body-specific metadata from a previous response is no longer valid.
        foreach (array_keys($Response->Headers) as $Name) {
            if (in_array(strtolower($Name), ['content-length', 'content-md5', 'etag', 'content-encoding'], true)) { unset($Response->Headers[$Name]); }
        }
        $Response = $Response->WithHeader('content-type', 'text/html; charset=UTF-8');
        return $Response;
    }

    protected function Json(mixed $Data, int $StatusCode = 200, array $Headers = []): JsonResponse
    {
        return new JsonResponse($Data, $StatusCode, $Headers);
    }

    protected function GetParameter(string $Name, mixed $Default = null): mixed
    {
        $Parameters = $this->Context()->Parameters ?? throw ExceptionMessages::Attach(
            new \LogicException('No application parameter provider was configured for this controller.'),
            'ender.controller.parameters_unavailable',
        );
        return $Parameters($Name, $Default);
    }

    protected function GetUser(): ?Principal
    {
        $User = $this->GetRequest()->Attribute(Principal::class);
        if ($User !== null && !$User instanceof Principal) {
            throw ExceptionMessages::Attach(
                new \LogicException('Invalid authenticated principal on the request.'),
                'ender.controller.identity_invalid',
            );
        }
        return $User;
    }

    protected function IsGranted(string $Permission, mixed $Subject = null): bool
    {
        $User = $this->GetUser();
        return $User !== null && $this->Service(AuthorizationChecker::class)->IsGranted($User, $Permission, $Subject);
    }

    protected function DenyAccessUnlessGranted(string $Permission, mixed $Subject = null): void
    {
        if (!$this->IsGranted($Permission, $Subject)) { throw $this->CreateAccessDeniedException(); }
    }

    protected function GenerateCsrfToken(string $Purpose): string
    {
        return $this->Service(CsrfTokenManager::class)->Generate($this->GetSession(), $Purpose);
    }

    protected function IsCsrfTokenValid(string $Purpose, mixed $Token): bool
    {
        return is_string($Token) && $this->Service(CsrfTokenManager::class)->IsValid($this->GetSession(), $Purpose, $Token);
    }

    protected function ConsumeCsrfToken(string $Purpose, mixed $Token): bool
    {
        return is_string($Token) && $this->Service(CsrfTokenManager::class)->Consume($this->GetSession(), $Purpose, $Token);
    }

    protected function CreateNotFoundException(string $Message = 'Not Found', ?\Throwable $Previous = null): HttpException
    {
        return new HttpException(404, $Message, $Previous);
    }

    protected function CreateAccessDeniedException(string $Message = 'Access Denied', ?\Throwable $Previous = null): HttpException
    {
        return new HttpException(403, $Message, $Previous);
    }

    private function Context(): ControllerContext
    {
        return $this->Context ?? throw ExceptionMessages::Attach(
            new \LogicException('Controller helpers require an active action context. Use RouteLoader or ControllerInvoker.'),
            'ender.controller.context_missing',
        );
    }

    private function Service(string $Id): object
    {
        $Services = $this->Context()->Services;
        if (!$Services->Has($Id)) {
            throw ExceptionMessages::Attach(
                new \LogicException('Controller helper requires the configured service: ' . $Id),
                'ender.controller.service_unavailable',
            );
        }
        $Service = $Services->Get($Id);
        if (!$Service instanceof $Id) {
            throw ExceptionMessages::Attach(
                new \LogicException('Invalid controller service: ' . $Id),
                'ender.controller.service_unavailable',
            );
        }
        return $Service;
    }
}
