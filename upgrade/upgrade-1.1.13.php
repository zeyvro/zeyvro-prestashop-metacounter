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

/**
 * v1.1.13 - Al actualizar desde 1.1.7 o anteriores en PrestaShop 8 con OPcache, el primer clic en «Configurar» daba error 500 («Method of module cannot be found»): esa petición seguía con la clase vieja. Ahora la actualización limpia la caché del módulo, deja la versión hecha y recarga la misma página con la clase nueva.
 *
 * Sin cambios de esquema. Invalida en OPcache solo los .php del propio modulo, para que la siguiente
 * peticion sirva ya la clase principal nueva. NUNCA opcache_reset(). Si no puede, lo anota en el log
 * de PrestaShop y la actualizacion sigue. Idempotente.
 */
function upgrade_module_1_1_13($module)
{
    $ok = false;
    if (filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOLEAN)) {
        $ok = function_exists('opcache_invalidate');
        if ($ok) {
            try {
                $files = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator(_PS_MODULE_DIR_ . 'zeyvrometacounter/', FilesystemIterator::SKIP_DOTS)
                );
                foreach ($files as $file) {
                    if ($file->isFile() && strtolower($file->getExtension()) === 'php'
                        && !@opcache_invalidate($file->getPathname(), true)
                    ) {
                        $ok = false;
                    }
                }
            } catch (Throwable $e) {
                $ok = false;
            }
        }
        if (!$ok) {
            PrestaShopLogger::addLog(
                'zeyvrometacounter upgrade 1.1.13: OPcache not invalidated, the server may still serve the old code',
                2, null, 'Zeyvrometacounter', 0, true
            );
        }
    }

    // v1.1.13 - Con OPcache, esta peticion sigue con la clase vieja del modulo (la que habia antes de subir el ZIP):
    // una pagina que use metodos nuevos daria 500. Ya invalidada la cache, se deja la version hecha y se pide otra
    // vez la misma pagina, que carga la clase nueva. Solo en GET del BO fuera de la gestion de modulos.
    if (!empty($ok) && PHP_SAPI !== 'cli' && isset($module->version) && version_compare($module->version, '1.1.13', '<')
        && isset($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']) && $_SERVER['REQUEST_METHOD'] === 'GET'
        && strpos((string) $_SERVER['REQUEST_URI'], '/improve/modules/') === false
    ) {
        Configuration::updateValue('ZEYVROMETACOUNTER_VERSION', '1.1.13');
        Db::getInstance()->execute(
            'UPDATE `' . _DB_PREFIX_ . 'module` SET `version` = "1.1.13" WHERE `name` = "zeyvrometacounter"'
        );
        Tools::redirectAdmin((string) $_SERVER['REQUEST_URI']);
    }

    return true;
}
