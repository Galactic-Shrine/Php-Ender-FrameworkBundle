<?php

declare(strict_types=1);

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

/** Optional convenience wiring; individual components do not require this bundle. */
final class FrameworkFactory
{
    public static function Create(string $ProjectDirectory, bool $LoadDotenv = true): Runtime
    {
        $Runtime = new Runtime($ProjectDirectory);
        $Runtime->Boot($LoadDotenv);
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
        $Runtime->OnTerminate(static fn (Runtime $Runtime) => $Plugins->DisableAll());

        return $Runtime;
    }
}
