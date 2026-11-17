<?php declare(strict_types=1);
/*
 * This file is part of Ender\FrameworkBundle.
 *
 * Copyright (c) Galactic-Shrine <support@galactic-shrine.com> and Contributors
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 *
 */
namespace GalacticShrine\Ender\FrameworkBundle;

use GalacticShrine\Ender\Bridge\GsId\GsIdFactory;
use GalacticShrine\Ender\Config\ConfigRepository;
use GalacticShrine\Ender\EventDispatcher\EventDispatcher;
use GalacticShrine\Ender\Identity\IdentityManager;
use GalacticShrine\Ender\Messenger\EnvelopeFactory;
use GalacticShrine\Ender\Messenger\MessageBus;
use GalacticShrine\Ender\Plugin\PluginManager;
use GalacticShrine\Ender\Runtime\Runtime;
use GalacticShrine\Ender\TextManager\TextManager;
use GalacticShrine\Ender\Worker\Worker;
use GalacticShrine\Ender\Security\Authorization\AuthorizationChecker;
use GalacticShrine\Ender\Security\Authorization\RolePermissionProvider;
use GalacticShrine\Ender\Session\SessionManager;
use GalacticShrine\Ender\Session\Storage\InMemorySessionStorage;
use GalacticShrine\Ender\Csrf\CsrfTokenManager;
use GalacticShrine\Ender\Authentication\Password\PasswordHasher;
use GalacticShrine\Ender\RateLimiter\RateLimiter;
use GalacticShrine\Ender\RateLimiter\Storage\InMemoryAttemptStorage;

/** 
 * Optional convenience wiring; individual components do not require this bundle.
 * 
 * Câblage de commodité facultatif ; les composants individuels ne nécessitent pas ce bundle.
 */
final class FrameworkFactory {

    public static function Create(string $ProjectDirectory, bool $LoadDotEnv = true): Runtime {

        $Runtime = new Runtime($ProjectDirectory);
        $Runtime->Boot($LoadDotEnv);
        $Services = $Runtime->Services();
        $Identity = new IdentityManager('gsid');
        $Identity->Register('gsid', new GsIdFactory());
        $Events = new EventDispatcher();
        $Messages = new MessageBus();
        $Plugins = new PluginManager($Services, $Events);

        $Services->Set(IdentityManager::class, $Identity);
        $Services->Set(ConfigRepository::class, new ConfigRepository());
        $Services->Set(TextManager::class, new TextManager());
        $Services->Set(EventDispatcher::class, $Events);
        $Services->Set(PluginManager::class, $Plugins);
        $Services->Set(MessageBus::class, $Messages);
        $Services->Set(EnvelopeFactory::class, new EnvelopeFactory($Identity));
        $Services->Set(Worker::class, new Worker($Messages));
        $RolePermissions = new RolePermissionProvider();
        $Services->Set(RolePermissionProvider::class, $RolePermissions);
        $Services->Set(AuthorizationChecker::class, new AuthorizationChecker($RolePermissions));
        // Default session storage is deliberately in-memory (development only).
        // Applications must replace it with a durable, concurrency-safe storage.
        $Services->Set(SessionManager::class, new SessionManager(
            Storage: new InMemorySessionStorage(),
            GenerateId: static fn (): string => $Identity->Generate()->ToStorageString(),
        ));
        $Services->Set(CsrfTokenManager::class, new CsrfTokenManager());
        $Services->Set(PasswordHasher::class, new PasswordHasher());
        // Development-only default: replace with a shared atomic store for multi-worker deployments.
        $Services->Set(RateLimiter::class, new RateLimiter(new InMemoryAttemptStorage()));
        $Runtime->OnTerminate(static fn (Runtime $Runtime) => $Plugins->DisableAll());

        return $Runtime;
    }
}
