<?php
declare(strict_types=1);
namespace GalacticShrine\Ender\FrameworkBundle\Tests;

use GalacticShrine\Ender\Application\{ApiKernel, Bootstrap, WebKernel};
use GalacticShrine\Ender\Bridge\HttpSession\SessionMiddleware;
use GalacticShrine\Ender\FrameworkBundle\Controller\AbstractController;
use GalacticShrine\Ender\HttpFoundation\{Request, Response};
use GalacticShrine\Ender\Session\SessionManager;
use GalacticShrine\Ender\Session\Storage\FileSessionStorage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StoredActionController extends AbstractController
{
    public function __construct(private string $Greeting) {}
    public function Save(): Response { $this->AddFlash('success', $this->Greeting); return $this->RedirectToRoute('home', ['from' => 'save'], 303); }
    public function Index(): Response { return $this->Render('index.odyssey', ['messages' => $this->GetFlashes('success'), 'name' => $this->GetParameter('name')]); }
    public function Api(): Response { return $this->Json(['name' => $this->GetParameter('name')]); }
}

final class StoredControllerTest extends TestCase
{
    private string $Root;
    private array $Environment;
    protected function setUp(): void
    {
        $this->Root = sys_get_temp_dir() . '/ender-controllers-' . bin2hex(random_bytes(8));
        mkdir($this->Root, 0700); mkdir($this->Root . '/templates');
        file_put_contents($this->Root . '/templates/index.odyssey', '<html><body>{{ name }}{% for message in messages %}<p>{{ message }}</p>{% endfor %}</body></html>');
        $this->Environment = [$_SERVER, $_ENV];
        $_SERVER['APP_ENV'] = 'test'; $_SERVER['ENDER_CONFIG_KEY'] = 'controllers';
    }
    protected function tearDown(): void
    {
        [$_SERVER, $_ENV] = $this->Environment;
        gc_collect_cycles();
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->Root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $File) {
            $File->isDir() ? rmdir($File->getPathname()) : unlink($File->getPathname());
        }
        rmdir($this->Root);
    }
    public static function Backends(): array { return [['json'], ['sqlite'], ['yaml']]; }
    #[DataProvider('Backends')]
    public function testPersistedRoutesRenderFlashOnceAcrossNewWebKernels(string $Backend): void
    {
        if ($Backend === 'yaml' && !extension_loaded('yaml')) { $this->markTestSkipped('Optional ext-yaml missing.'); }
        $_SERVER['ENDER_CONFIG_BACKEND'] = $Backend;
        $_SERVER['ENDER_CONFIG_PATH'] = $this->Root . ($Backend === 'sqlite' ? '/config.sqlite' : '/settings');
        $Bootstrap = Bootstrap::FromDirectory($this->Root);
        $Storage = $Bootstrap->Open(true);
        try {
            $Storage->Initialize();
            $Storage->Store->Save('controllers', 0, ['schema' => 1,
                'parameters' => ['name' => '<stored>', 'greeting' => '<saved>', 'framework' => ['middlewares' => [SessionMiddleware::class]]],
                'modules' => [], 'commands' => [],
                'services' => [
                    FileSessionStorage::class => ['class' => FileSessionStorage::class, 'arguments' => ['%project_dir%/sessions']],
                    SessionManager::class => ['class' => SessionManager::class, 'arguments' => [['service' => FileSessionStorage::class]]],
                    SessionMiddleware::class => ['class' => SessionMiddleware::class, 'arguments' => [['service' => SessionManager::class], 'ender_test', false]],
                    StoredActionController::class => ['class' => StoredActionController::class, 'arguments' => [['parameter' => 'greeting']]],
                ],
                'routes' => ['home' => ['path' => '/', 'controller' => [StoredActionController::class, 'Index']],
                    'save' => ['path' => '/save', 'methods' => ['POST'], 'controller' => [StoredActionController::class, 'Save']],
                    'api' => ['path' => '/api', 'controller' => [StoredActionController::class, 'Api']]],
            ]);
        } finally { $Storage->Close(); }
        $Saved = (new WebKernel($this->Root))->Handle(new Request('POST', '/save'));
        self::assertSame(303, $Saved->StatusCode); self::assertSame('/?from=save', $Saved->Header('location')); self::assertCount(1, $Saved->Cookies);
        $Headers = ['cookie' => $Saved->Cookies[0]->Name . '=' . $Saved->Cookies[0]->Value];
        $Page = (new WebKernel($this->Root))->Handle(new Request('GET', '/', $Headers));
        self::assertSame(200, $Page->StatusCode); self::assertStringContainsString('&lt;stored&gt;', $Page->Content);
        self::assertStringContainsString('<p>&lt;saved&gt;</p>', $Page->Content); self::assertSame('private, no-store', $Page->Header('cache-control'));
        $Reload = (new WebKernel($this->Root))->Handle(new Request('GET', '/', $Headers));
        self::assertStringNotContainsString('saved', $Reload->Content);
        $Json = (new ApiKernel($this->Root))->Handle(new Request('GET', '/api'));
        self::assertSame(200, $Json->StatusCode); self::assertSame(['name' => '<stored>'], json_decode($Json->Content, true));
    }
}
