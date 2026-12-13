<?php
/**
 * Zeyvro PrestaShop Module
 *
 * @author    Zeyvro <admin@zeyvro.com>
 * @copyright 2026 Zeyvro
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/classes/ZeyvroModuleTrait.php';
require_once __DIR__ . '/classes/ZeyvroPhoneHome.php';

class Zeyvrometacounter extends Module
{
    use ZeyvroModuleTrait;

    public const ZV_TAB_CLASS = '';
    public const ZV_TAB_NAME = '';
    public const ZV_TAB_ICON = '';
    public const ZV_ADS_VARIANT = 'free';
    public const ZV_SCHEMA_TABV = 'A';
    public const ZV_SCHEMA_KEY = 'ZEYVROMETACOUNTER_TABV';
    public const ZV_LICENSE_TYPE = 'free';

    public function __construct()
    {
        $this->name = 'zeyvrometacounter';
        $this->tab = 'seo';
        $this->version = '1.2.0';
        $this->author = 'Zeyvro';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => '9.2.1'];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Zeyvro Meta Counter');
        $this->description = $this->l('Adds an SEO-oriented character counter (60 for meta_title, 160 for meta_description) to PrestaShop backoffice forms. Hides the native counter on the V2 product page to avoid duplication.');
        $this->confirmUninstall = $this->l('Uninstall Zeyvro Meta Counter?');

        // §7.1 — Auto-upgrade al subir ZIP por BO
        if (defined('_PS_ADMIN_DIR_') && !defined('ZEYVROMETACOUNTER_UPGRADING')) {
            $this->runAutoUpgrade();
        }
    }

    public function install(): bool
    {
        $ok = parent::install()
            && $this->registerHook('actionAdminControllerSetMedia');
        if ($ok) {
            // lista 1 (#670): aviso con dominio y versiones; nunca hace fallar la instalación.
            (new ZeyvroPhoneHome($this, $this->context))->sendInstallNotice('install');
        }

        return $ok;
    }

    public function uninstall(): bool
    {
        return parent::uninstall();
    }

    public function hookActionAdminControllerSetMedia($params): void
    {
        $controller = $this->context->controller;
        if (!is_object($controller)) {
            return;
        }
        $controller->addCSS($this->_path . 'views/css/meta-counter.css');
        $controller->addJS($this->_path . 'views/js/meta-counter.js');
    }

    // ─── AUTO-UPGRADE §7.1 ───────────────────────────────────────────────────

    private function runAutoUpgrade(): void
    {
        // v1.1.4 — En la gestión de módulos del BO (subir el ZIP, «Actualizar»…) el core ya ejecuta él mismo los
        // upgrade/*.php. Adelantarlos aquí hace que PS 9.1 los vea duplicados (Module::runUpgradeModule) y responda
        // status=false aunque la actualización se haya hecho. En el resto de peticiones del BO sigue igual: PS 9.0.0
        // no aplica los upgrade/*.php al subir el ZIP y es esto lo que lo cubre.
        if (self::isModuleManagerRequest()) {
            return;
        }

        try {
            $installed = (string) Configuration::get('ZEYVROMETACOUNTER_VERSION');
            if (!$installed || !preg_match('/^\d+\.\d+\.\d+$/', $installed)) {
                $installed = (string) Db::getInstance()->getValue(
                    'SELECT `version` FROM `' . _DB_PREFIX_ . 'module`
                     WHERE `name` = "zeyvrometacounter"'
                );
            }
            if (!$installed || !preg_match('/^\d+\.\d+\.\d+$/', $installed)) {
                return;
            }
            $xmlPath = __DIR__ . '/config.xml';
            if (!file_exists($xmlPath)) {
                return;
            }
            $xml = @simplexml_load_file($xmlPath);
            if (!$xml) {
                return;
            }
            $target = (string) $xml->version;
            if (!preg_match('/^\d+\.\d+\.\d+$/', $target)) {
                return;
            }
            if (version_compare($installed, $target, '>=')) {
                return;
            }
            define('ZEYVROMETACOUNTER_UPGRADING', true);
            $scripts = glob(__DIR__ . '/upgrade/upgrade-*.php');
            if ($scripts) {
                usort($scripts, function ($a, $b) {
                    $va = preg_replace('/.*upgrade-(.+)\.php$/', '$1', $a);
                    $vb = preg_replace('/.*upgrade-(.+)\.php$/', '$1', $b);

                    return version_compare($va, $vb);
                });
                foreach ($scripts as $script) {
                    $sv = preg_replace('/.*upgrade-(.+)\.php$/', '$1', $script);
                    if (version_compare($sv, $installed, '>') && version_compare($sv, $target, '<=')) {
                        include_once $script;
                        $fn = 'upgrade_module_' . str_replace('.', '_', $sv);
                        if (function_exists($fn) && !$fn($this)) {
                            PrestaShopLogger::addLog(
                                'zeyvrometacounter: upgrade script ' . $sv . ' failed',
                                3, null, 'zeyvrometacounter', 0, true
                            );

                            return;
                        }
                    }
                }
            }
            Configuration::updateValue('ZEYVROMETACOUNTER_VERSION', $target);
            Db::getInstance()->execute(
                'UPDATE `' . _DB_PREFIX_ . 'module` SET `version` = "' . pSQL($target) . '"
                 WHERE `name` = "zeyvrometacounter"'
            );
            @Tools::clearSmartyCache();
            @Media::clearCache();
        } catch (Throwable $t) {
            PrestaShopLogger::addLog(
                'zeyvrometacounter auto-upgrade error: ' . $t->getMessage(),
                3, null, 'zeyvrometacounter', 0, true
            );
        }
    }

    /**
     * v1.1.8 — Configure: solo el bloque de aviso de instalación (opt-in RGPD, casilla sin marcar).
     * El módulo no tenía página de configuración; su función no cambia.
     */
    public function getContent()
    {
        $phoneHome = new ZeyvroPhoneHome($this, $this->context);
        $res = $phoneHome->process(true);
        $output = '';
        foreach ($res['confirmations'] as $msg) {
            $output .= $this->displayConfirmation($msg);
        }
        foreach ($res['errors'] as $msg) {
            $output .= $this->displayError($msg);
        }

        // v1.2.0 — panel de publicidad dinamica de Zeyvro (modulo gratis): feed remoto con fallback generico.
        return $output . $phoneHome->render() . $this->renderZeyvroAds();
    }

    /**
     * true = la petición actual es la gestión de módulos del BO (rutas Symfony /improve/modules/…:
     * admin_module_import, admin_module_manage_action, admin_module_manage_update_all…), donde
     * ModuleManager ya ejecuta los upgrade/*.php.
     */
    private static function isModuleManagerRequest(): bool
    {
        $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';

        return strpos($uri, '/improve/modules/') !== false;
    }
}
