<?php

declare(strict_types=1);

namespace GalacticShrine\Ender\FrameworkBundle;

use GalacticShrine\Ender\Bridge\GsId\GsIdFactory;
use GalacticShrine\Ender\Config\ConfigRepository;
use GalacticShrine\Ender\Identity\IdentityManager;
use GalacticShrine\Ender\Runtime\Runtime;
use GalacticShrine\Ender\TextManager\TextManager;

/** Standard (optional) Ender bundle wiring: GsId is the default ID provider. */
final class FrameworkFactory
{
    public static function Create(string $ProjectDirectory, bool $LoadDotenv = true): Runtime
    {
        $Runtime = new Runtime($ProjectDirectory);
        $Runtime->Boot($LoadDotenv);
        $Container = $Runtime->Services();
        $Identity = new IdentityManager('gsid');
        $Identity->Register('gsid', new GsIdFactory());
        $Container->Set(IdentityManager::class, $Identity);
        $Container->Set(ConfigRepository::class, new ConfigRepository());
        $Container->Set(TextManager::class, new TextManager());
        return $Runtime;
    }
}
