<?php
declare(strict_types=1);
namespace GalacticShrine\Ender\FrameworkBundle\Tests;

use GalacticShrine\Ender\Csrf\CsrfTokenManager;
use GalacticShrine\Ender\DependencyInjection\Container;
use GalacticShrine\Ender\FrameworkBundle\Controller\{AbstractController, ControllerContext, ControllerInvoker};
use GalacticShrine\Ender\HttpFoundation\{HttpException, JsonResponse, RedirectResponse, Request, Response};
use GalacticShrine\Ender\HttpKernel\HttpKernel;
use GalacticShrine\Ender\Routing\Router;
use GalacticShrine\Ender\Security\Authorization\{AuthorizationChecker, RolePermissionProvider};
use GalacticShrine\Ender\Session\{Session, SessionManager};
use GalacticShrine\Ender\Session\Flash\FlashBag;
use GalacticShrine\Ender\Session\Storage\InMemorySessionStorage;
use GalacticShrine\Ender\Template\TemplateRenderer;
use GalacticShrine\Ender\OdysseyBridge\OdysseyTemplateEngine;
use GalacticShrine\Odyssey\Environment\Environment;
use GalacticShrine\Odyssey\Loader\ArrayLoader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TestController extends AbstractController
{
    public function __construct(private string $Greeting = 'Bonjour') {}
    public function Page(): Response { return $this->Render('hello.odyssey', ['name' => '<Luna>', 'greeting' => $this->Greeting]); }
    public function View(): string { return $this->RenderView('hello.odyssey', ['name' => '<Luna>', 'greeting' => $this->Greeting]); }
    public function Custom(): Response { return $this->Render('hello.odyssey', ['name' => 'Luna', 'greeting' => $this->Greeting], new Response('old', 422, ['x-result' => 'invalid', 'ETag' => 'old', 'Content-Length' => '3', 'content-type' => 'text/plain', 'Content-Encoding' => 'gzip'])); }
    public function Data(): Response { return $this->Json(['name' => '<Luna>', 'greeting' => $this->GetParameter('greeting'), 'fallback' => $this->GetParameter('missing', 'default')], 201, ['x-test' => 'json']); }
    public function Go(): Response { return $this->RedirectToRoute('hello', ['name' => 'Luna / 星', 'page' => 2, 'q' => 'a b', '_fragment' => 'résultat'], 303); }
    public function Save(): Response { $this->AddFlash('success', '<saved>'); $this->AddFlash('warning', 'second'); return $this->Redirect('/hello/Luna', 303); }
    public function Messages(): Response { return $this->Json(['peek' => $this->PeekFlashes('success'), 'first' => $this->GetFlashes('success'), 'second' => $this->GetFlashes('success'), 'rest' => $this->GetFlashes()]); }
    public function Missing(): never { throw $this->CreateNotFoundException('private missing detail'); }
    public function Denied(): never { throw $this->CreateAccessDeniedException('private denied detail'); }
    public function Protected(): Response { $this->DenyAccessUnlessGranted('edit'); return $this->Json(['allowed' => true]); }
    public function Token(): string { return $this->GenerateCsrfToken('save'); }
    public function Valid(mixed $Token): bool { return $this->IsCsrfTokenValid('save', $Token); }
    public function Consume(mixed $Token): bool { return $this->ConsumeCsrfToken('save', $Token); }
    public function Path(): string { return $this->GetRequest()->Path; }
    public function Nested(ControllerContext $Other): array { return [$this->Path(), $this->WithContext($Other, fn () => $this->Path()), $this->Path()]; }
    public function Fail(): never { throw new \RuntimeException('action failed'); }
}

final class AbstractControllerTest extends TestCase
{
    private function Services(): Container
    {
        $Services = new Container();
        $Router = new Router(); $Router->Add(['GET'], '/hello/{name}', static fn () => new Response(), 'hello');
        $Services->Set(Router::class, $Router);
        $Services->Set(TemplateRenderer::class, new TemplateRenderer(new OdysseyTemplateEngine(new Environment(new ArrayLoader([
            'hello.odyssey' => '<p>{{ greeting }} {{ name }}</p>',
        ])))));
        $Services->Set(CsrfTokenManager::class, new CsrfTokenManager());
        $Services->Set(AuthorizationChecker::class, new AuthorizationChecker(new RolePermissionProvider()));
        return $Services;
    }
    public function testRenderUsesOdysseyEscapingAndCustomResponse(): void
    {
        $Controller = new TestController(); $Invoker = new ControllerInvoker($this->Services());
        $Page = $Invoker->Invoke($Controller, 'Page', new Request('GET', '/'));
        self::assertSame('<p>Bonjour &lt;Luna&gt;</p>', $Page->Content);
        self::assertSame('text/html; charset=UTF-8', $Page->Header('content-type'));
        $Custom = $Invoker->Invoke($Controller, 'Custom', new Request('GET', '/'));
        self::assertSame(422, $Custom->StatusCode); self::assertSame('invalid', $Custom->Header('x-result'));
        self::assertSame('text/html; charset=UTF-8', $Custom->Header('content-type'));
        self::assertNull($Custom->Header('content-encoding'));
        self::assertNull($Custom->Header('etag')); self::assertNull($Custom->Header('content-length'));
        self::assertSame('<p>Bonjour &lt;Luna&gt;</p>', $Controller->WithContext(new ControllerContext($this->Services(), new Request('GET', '/')), $Controller->View(...)));
    }
    public function testJsonAndParametersAndEncodedRedirect(): void
    {
        $Invoker = new ControllerInvoker($this->Services(), static fn ($Name, $Default) => $Name === 'greeting' ? 'Stored' : $Default);
        $Response = $Invoker->Invoke(new TestController(), 'Data', new Request('GET', '/'));
        self::assertSame(201, $Response->StatusCode);
        self::assertSame(['name' => '<Luna>', 'greeting' => 'Stored', 'fallback' => 'default'], json_decode($Response->Content, true));
        self::assertStringNotContainsString('<Luna>', $Response->Content);
        self::assertSame('application/json; charset=UTF-8', $Response->Header('content-type'));
        $Redirect = $Invoker->Invoke(new TestController(), 'Go', new Request('POST', '/'));
        self::assertSame(303, $Redirect->StatusCode);
        self::assertSame('/hello/Luna%20%2F%20%E6%98%9F?page=2&q=a%20b#r%C3%A9sultat', $Redirect->Header('location'));
    }
    public function testFlashSurvivesPersistenceIsConsumedOnceAndDoesNotLeakBetweenSessions(): void
    {
        $Sessions = new SessionManager(new InMemorySessionStorage());
        $First = $Sessions->Start(); $Other = $Sessions->Start();
        $Controller = new TestController(); $Invoker = new ControllerInvoker($this->Services());
        $Saved = $Invoker->Invoke($Controller, 'Save', new Request('POST', '/', Attributes: [Session::class => $First]));
        self::assertSame('private, no-store', $Saved->Header('cache-control'));
        $Sessions->Save($First);
        $Reloaded = $Sessions->Start($First->Id());
        $Response = $Invoker->Invoke($Controller, 'Messages', new Request('GET', '/', Attributes: [Session::class => $Reloaded]));
        self::assertSame(['peek' => ['<saved>'], 'first' => ['<saved>'], 'second' => [], 'rest' => ['warning' => ['second']]], json_decode($Response->Content, true));
        self::assertSame('private, no-store', $Response->Header('cache-control'));
        $Sessions->Save($Reloaded);
        self::assertSame([], (new FlashBag($Sessions->Start($First->Id())))->Peek());
        self::assertSame([], (new FlashBag($Other))->Peek());
    }
    public function testFlashRejectsObjectsWithoutChangingSession(): void
    {
        $Session = new Session(str_repeat('a', 64)); $Bag = new FlashBag($Session);
        $Bag->Add('success', 'before'); $Before = $Session->Values();
        try { $Bag->Add('error', new \stdClass()); self::fail('Object accepted'); } catch (\InvalidArgumentException) {}
        self::assertSame($Before, $Session->Values());
        $Session->MarkPersisted(); self::assertSame([], $Bag->Get('absent')); self::assertFalse($Session->IsDirty());
    }
    public function testContextRestoredAfterNestedActionsAndExceptions(): void
    {
        $Controller = new TestController(); $Services = $this->Services();
        $Outer = new ControllerContext($Services, new Request('GET', '/outer'));
        $Inner = new ControllerContext($Services, new Request('GET', '/inner'));
        self::assertSame(['/outer', '/inner', '/outer'], $Controller->WithContext($Outer, fn () => $Controller->Nested($Inner)));
        try { $Controller->WithContext($Outer, $Controller->Fail(...)); self::fail('Action did not fail'); } catch (\RuntimeException $Error) { self::assertSame('action failed', $Error->getMessage()); }
        $this->expectException(\LogicException::class); $Controller->Path();
    }
    public function testMissingSessionFailsExplicitly(): void
    {
        $this->expectException(\LogicException::class); $this->expectExceptionMessage('SessionMiddleware');
        (new ControllerInvoker($this->Services()))->Invoke(new TestController(), 'Save', new Request('POST', '/'));
    }
    public function testMissingTemplateServiceFailsExplicitly(): void
    {
        $this->expectException(\LogicException::class); $this->expectExceptionMessage(TemplateRenderer::class);
        (new ControllerInvoker(new Container()))->Invoke(new TestController(), 'Page', new Request('GET', '/'));
    }
    public function testCsrfValidationDoesNotConsumeButConsumeIsOneTime(): void
    {
        $Controller = new TestController(); $Context = new ControllerContext($this->Services(), new Request('GET', '/', Attributes: [Session::class => new Session(str_repeat('a', 64))]));
        $Controller->WithContext($Context, function () use ($Controller): void {
            $Token = $Controller->Token();
            self::assertTrue($Controller->Valid($Token)); self::assertTrue($Controller->Valid($Token));
            self::assertFalse($Controller->Valid(['invalid']));
            self::assertTrue($Controller->Consume($Token)); self::assertFalse($Controller->Consume($Token));
        });
    }
    public function testExpectedHttpErrorsAndAnonymousAuthorizationKeepTheirStatus(): void
    {
        $Services = $this->Services(); $Router = $Services->Get(Router::class); $Invoker = new ControllerInvoker($Services);
        foreach (['Missing' => 404, 'Denied' => 403, 'Protected' => 403] as $Action => $Status) {
            $Router->Add(['GET'], '/' . $Action, fn ($Request) => $Invoker->Invoke(new TestController(), $Action, $Request));
            $Response = (new HttpKernel($Router))->Handle(new Request('GET', '/' . $Action));
            self::assertSame($Status, $Response->StatusCode); self::assertStringNotContainsString('private', $Response->Content);
            self::assertSame('', (new HttpKernel($Router))->Handle(new Request('HEAD', '/' . $Action))->Content);
        }
    }
    public function testAuthenticatedPermissionUsesTheRequestPrincipal(): void
    {
        $Services = $this->Services();
        $Provider = new RolePermissionProvider(); $Provider->SetRole('editor', ['edit']);
        $Services->Set(AuthorizationChecker::class, new AuthorizationChecker($Provider));
        $Principal = new \GalacticShrine\Ender\Security\Principal((new \GalacticShrine\Ender\Bridge\GsId\GsIdFactory())->Generate(), ['editor']);
        $Invoker = new ControllerInvoker($Services);
        $Response = $Invoker->Invoke(new TestController(), 'Protected', new Request('POST', '/', Attributes: [\GalacticShrine\Ender\Security\Principal::class => $Principal]));
        self::assertSame(['allowed' => true], json_decode($Response->Content, true));
        $Provider->SetRole('editor', []);
        try { $Invoker->Invoke(new TestController(), 'Protected', new Request('POST', '/', Attributes: [\GalacticShrine\Ender\Security\Principal::class => $Principal])); self::fail('Revoked permission accepted'); }
        catch (HttpException $Error) { self::assertSame(403, $Error->StatusCode); }
    }
    public static function InvalidRedirects(): array
    {
        return [['', 302], ["/ok\r\nX-Test: bad", 302], ['javascript:alert(1)', 302], ['//example.com', 302], ['/\\example.com', 302], ['/ok', 200], ['/ok', 304]];
    }
    #[DataProvider('InvalidRedirects')]
    public function testUnsafeRedirectsAndInvalidStatusesAreRejected(string $Url, int $Status): void
    {
        $this->expectException(\InvalidArgumentException::class); new RedirectResponse($Url, $Status);
    }
    public function testExplicitExternalRedirectAndCaseInsensitiveLocation(): void
    {
        $Response = new RedirectResponse('https://example.com/ok', 307, ['Location' => '/ignored']);
        self::assertSame('https://example.com/ok', $Response->Header('location')); self::assertCount(2, $Response->Headers);
    }
    public function testInvalidJsonDoesNotSilentlyProduceAnEmptyResponse(): void
    {
        $this->expectException(\JsonException::class); new JsonResponse(['invalid' => INF]);
    }
    public function testUrlQueryArraysAndReservedCharacters(): void
    {
        $Router = $this->Services()->Get(Router::class);
        self::assertSame('/hello/A%2FB?filter%5Btag%5D=a%26b#part%20one', $Router->Generate('hello', ['name' => 'A/B', 'filter' => ['tag' => 'a&b'], '_fragment' => 'part one']));
        $this->expectException(\InvalidArgumentException::class); $Router->Generate('hello', ['name' => 'Luna', 'q' => new \stdClass()]);
    }
}
