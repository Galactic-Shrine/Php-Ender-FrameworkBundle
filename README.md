# ender/framework-bundle

Câblage standard Ender via FrameworkFactory et classe de base HTTP **Controller/AbstractController.php**. PHP 8.4+, namespace GalacticShrine\Ender\FrameworkBundle.

AbstractController fournit AddFlash, GetFlashes, PeekFlashes, Redirect, RedirectToRoute, GenerateUrl, Render, RenderView, Json, GetParameter, GetRequest, GetSession, GetUser, les helpers d'autorisation, de CSRF et les exceptions HTTP 403/404. Les dépendances métier restent dans le constructeur de chaque contrôleur. RouteLoader fournit automatiquement le contexte de l'action et le libère dans un finally.

Render utilise TemplateRenderer ; WebKernel configure OdysseyTE par défaut. Le bundle ne dépend pas directement du moteur Odyssey. Les flashs utilisent la session de la requête : configurer SessionMiddleware et un stockage persistant pour les redirections entre requêtes.

Le guide [CONTROLLERS.md](../Php-Ender-Documentation/CONTROLLERS.md) fournit les signatures, des exemples, la configuration, les limites et le lien de la démonstration.

Tests depuis Php-Ender-QualityAssurance :

    php vendor/bin/phpunit --configuration phpunit.xml --filter "AbstractControllerTest|StoredControllerTest" --do-not-record-test-run-history

Les composants restent indépendants et n'ont pas besoin de ce bundle pour fonctionner seuls.
