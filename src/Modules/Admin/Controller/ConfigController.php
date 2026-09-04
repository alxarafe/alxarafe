<?php

/*
 * Copyright (C) 2024-2026 Rafael San José <rsanjose@alxarafe.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace Modules\Admin\Controller;

use Alxarafe\Infrastructure\Persistence\Config;
use Alxarafe\Infrastructure\Http\Controller\ResourceController;
use Alxarafe\Infrastructure\Persistence\Database;
use Alxarafe\Infrastructure\Lib\Functions;
use Alxarafe\Infrastructure\Lib\Messages;
use Alxarafe\Infrastructure\Lib\Trans;
use Alxarafe\Infrastructure\Tools\ModuleManager;
use Modules\Admin\Service\DemoMode;
use Modules\Admin\Model\Migration;
use stdClass;
use Alxarafe\ResourceController\Component\Fields\Select;
use Alxarafe\ResourceController\Component\Fields\Select2;
use Alxarafe\ResourceController\Component\Fields\Text;
use Alxarafe\ResourceController\Component\Fields\Boolean;
use Alxarafe\Infrastructure\Attribute\Menu;

/**
 * Class ConfigController. App settings controller.
 */
#[Menu(
    menu: 'main_menu',
    label: 'settings',
    icon: 'fas fa-cogs',
    order: 10,
    permission: 'Admin.Config.doIndex',
    parent: 'Configuration'
)]
class ConfigController extends ResourceController
{
    /**
     * Array with availables languages
     *
     * @var array
     */
    public $languages;

    /**
     * Array containing the fields configuration for editing
     * @var array
     */
    public array $configFields = [];
    public $themes;
    public $dbtypes;

    public $db_create;
    public bool $pdo_connection = false;
    public bool $pdo_db_exists = false;
    protected bool $useTabs = true;

    protected function getModelClassName(): string
    {
        // Config is not a standard Eloquent Model, but we can treat it specially in handleRequest/fetchRecordData
        return 'Alxarafe\Infrastructure\Persistence\Config';
    }

    /**
     * Build the ViewDescriptor for the Config form.
     * Uses the new body format with Panel components.
     */
    public function getViewDescriptor(): array
    {
        // Demo mode: configuration is read-only. Disable saving and protect changes.
        $readOnly = DemoMode::isReadonlyConfig();
        if ($readOnly) {
            $this->protectChanges = true;
        }

        $tabs = $this->getTabs();
        $body = new \Alxarafe\ResourceController\Component\Container\TabGroup($tabs, ['id' => 'config-tabs']);

        $buttons = [
            ['label' => Trans::_('save_configuration'), 'icon' => 'fas fa-save', 'type' => 'primary', 'action' => 'submit', 'name' => 'save', 'disabled' => $readOnly],
        ];

        if ($this->pdo_connection) {
            if (!$this->pdo_db_exists) {
                $buttons[] = ['label' => Trans::_('create_database'), 'icon' => 'fas fa-database', 'type' => 'success', 'action' => 'submit', 'name' => 'createDatabase', 'disabled' => $readOnly];
            } else {
                $buttons[] = ['label' => Trans::_('go_migrations'), 'icon' => 'fas fa-sync', 'type' => 'success', 'action' => 'submit', 'name' => 'runMigrations', 'disabled' => $readOnly];
            }
            $buttons[] = ['label' => Trans::_('regenerate'), 'icon' => 'fas fa-redo', 'type' => 'warning', 'action' => 'submit', 'name' => 'regenerate', 'disabled' => $readOnly];
            $buttons[] = ['label' => Trans::_('exit'), 'icon' => 'fas fa-sign-out-alt', 'type' => 'danger', 'action' => 'submit', 'name' => 'exit'];
        }

        // Security: Clone data and clear the password before sending to the view
        $viewData = clone($this->data ?? new \stdClass());
        if (isset($viewData->db) && isset($viewData->db->pass)) {
            $viewData->db = clone $viewData->db;
            $viewData->db->pass = '';
        }

        return [
            'mode'     => $this->mode,
            'method'   => 'POST',
            'action'   => '?module=' . static::getModuleName() . '&controller=' . static::getControllerName(),
            'recordId' => 'current',
            'record'   => $viewData,
            'buttons'  => $buttons,
            'body'     => new \Alxarafe\ResourceController\Component\Container\Panel('', [$body], ['col' => 'col-12']),
            'disabled_title' => $readOnly ? Trans::_('config_readonly_demo') : null,
        ];
    }


    /**
     * Skip the standard buildConfiguration() since ConfigController
     * doesn't use structConfig for its form — getViewDescriptor() handles everything.
     */
    protected function buildConfiguration(): void
    {
        // No-op: Config form structure is defined in getViewDescriptor().
    }

    protected function setup(): void
    {
        // Buttons are defined in getViewDescriptor() instead of here,
        // because pdo_connection is not set until handleRequest() -> checkDatabaseStatus().
        // getViewDescriptor() runs in renderView(), which executes after handleRequest().
    }

    protected function getEditFields(): array
    {
        $this->languages = Trans::getAvailableLanguages();
        $this->themes = Functions::getThemes();
        $this->dbtypes = Database::getDbDrivers();

        // Create Timezone Field with Action
        $timezones = ['' => Trans::_('select_timezone')] + $this->getTimezones();
        $tzField = new Select2('main.timezone', Trans::_('timezone'), $timezones);
        $tzField->addAction(
            'fas fa-location-arrow',
            "const tz = Intl.DateTimeFormat().resolvedOptions().timeZone; if(tz) this.parentNode.querySelector('select').value = tz;",
            Trans::_('detect_timezone'),
            'btn-outline-primary'
        );

        return [
            'miscellaneous' => [
                new Select('main.theme', Trans::_('theme'), $this->themes),
                new Select('main.language', Trans::_('language'), $this->languages),
                $tzField,
                new Boolean('security.debug', Trans::_('use_debugbar')),
            ],
            'connection' => [
                new Select('db.type', Trans::_('db_type'), $this->dbtypes),
                new Text('db.host', Trans::_('db_host')),
                new Text('db.user', Trans::_('db_user')),
                new Text('db.pass', Trans::_('db_password'), ['type' => 'password']),
            ],
            'database_preferences' => [
                new Text('db.prefix', Trans::_('db_prefix')),
                new Text('db.charset', Trans::_('db_charset')),
                new Text('db.collation', Trans::_('db_collation')),
            ],
            'database' => [
                new Text('db.name', Trans::_('db_name')),
                new Text('db.port', Trans::_('db_port'), ['type' => 'number']),
            ]
        ];
    }

    protected function detectMode(): void
    {
        // Config is always in Edit Mode
        $this->mode = self::MODE_EDIT;
        $this->recordId = 'current';
    }

    protected function handleRequest(): void
    {
        if (isset($_GET['ajax'])) {
            if ($_GET['ajax'] === 'get_record') {
                $this->jsonResponse($this->fetchRecordData());
                exit;
            }
            if ($_GET['ajax'] === 'save_record' || (isset($_POST['action']) && $_POST['action'] === 'save')) {
                if (DemoMode::isReadonlyConfig()) {
                    $this->rejectConfigSave();
                    return;
                }
                $this->saveRecord();
                exit;
            }
            if (isset($_POST['action'])) {
                $method = 'do' . ucfirst($_POST['action']);
                if (method_exists($this, $method)) {
                    if (in_array($_POST['action'], ['createDatabase', 'runMigrations', 'regenerate'], true) && DemoMode::isReadonlyConfig()) {
                        $this->rejectConfigSave();
                        return;
                    }
                    $this->$method();
                    exit;
                }
            }
        }

        parent::handleRequest();
    }

    protected function fetchRecordData(): array
    {
        $config = Config::getConfig(true);

        // Security: Don't send the password to the client/inspector
        if (isset($config->db->pass)) {
            $config->db->pass = '';
        }

        return [
            'id' => 'current',
            'data' => $config,
            'meta' => [
                'model' => 'Config'
            ]
        ];
    }

    /**
     * Blocks config saving in demo/read-only mode.
     * Always called before any configuration mutation.
     */
    protected function rejectConfigSave(): void
    {
        Messages::addError(Trans::_('config_readonly_demo'));
        if (empty($_GET['ajax'])) {
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['flash_message'] = Trans::_('config_readonly_demo');
                $_SESSION['flash_type'] = 'danger';
            }
            Functions::httpRedirect($this->url('index', ['method' => 'general']) . '#');
            exit;
        }
        $this->jsonResponse(['status' => 'error', 'error' => Trans::_('config_readonly_demo')]);
    }

    protected function saveRecord(): void
    {
        // Demo mode: configuration cannot be saved.
        if (DemoMode::isReadonlyConfig()) {
            $this->rejectConfigSave();
            return;
        }

        $data = $_POST['data'] ?? [];

        // The resource editor posts flat field names (main.theme, db.host, ...),
        // but PHP converts dots in POST keys to underscores (main.theme -> main_theme),
        // so we parse the raw form body keeping the dotted keys intact.
        if (empty($data)) {
            $data = [];
            foreach (explode('&', file_get_contents('php://input')) as $pair) {
                if (!str_contains($pair, '=')) {
                    continue;
                }
                [$key, $value] = explode('=', $pair, 2);
                $key = urldecode($key);
                if (str_contains($key, '.')) {
                    $data[$key] = urldecode($value);
                }
            }
        }

        if (empty($data)) {
            $this->jsonResponse(['error' => Trans::_('no_data_provided')]);
            exit;
        }

        // Config::setConfig expects a stdClass with main, db, security sections.
        // If data is coming as 'main.theme', we need to unflatten it.
        $configData = Config::getConfig(true) ?? new stdClass();
        foreach ($data as $key => $value) {
            if (str_contains($key, '.')) {
                [$section, $prop] = explode('.', $key, 2);

                // Security: If the password field arrives empty, we don't overwrite the existing one.
                if ($section === 'db' && $prop === 'pass' && empty($value)) {
                    continue;
                }

                if (!isset($configData->$section)) {
                    $configData->$section = new stdClass();
                }
                $configData->$section->$prop = $value;
            }
        }

        if (Config::setConfig($configData)) {
            if (empty($_GET['ajax'])) {
                // Store flash message in session so it survives the redirect
                if (session_status() === PHP_SESSION_ACTIVE) {
                    $_SESSION['flash_message'] = Trans::_('settings_saved_successfully');
                    $_SESSION['flash_type'] = 'success';
                }
                Functions::httpRedirect($this->url('index', ['method' => 'general']) . '#');
                exit;
            }

            $this->jsonResponse([
                'status' => 'success',
                'message' => Trans::_('settings_saved_successfully')
            ]);
        } else {
            error_log("Alxarafe Config Error: Failed to save record in ConfigController. Check file permissions for config.json");
            if (empty($_GET['ajax'])) {
                if (session_status() === PHP_SESSION_ACTIVE) {
                    $_SESSION['flash_message'] = Trans::_('error_saving_settings');
                    $_SESSION['flash_type'] = 'danger';
                }
                Functions::httpRedirect($this->url('index', ['method' => 'general']) . '#');
                exit;
            }
            $this->jsonResponse(['status' => 'error', 'error' => Trans::_('error_saving_settings')]);
        }
    }

    /**
     * Returns the module name for use in url function
     *
     * @return string
     */
    public static function getModuleName(): string
    {
        return 'Admin';
    }

    /**
     * Returns the controller name for use in url function
     *
     * @return string
     */
    public static function getControllerName(): string
    {
        return 'Config';
    }

    /**
     * Determine if this controller requires authentication.
     * Use to allow access during installation (when DB/Tables are missing).
     */
    protected function shouldEnforceAuth(): bool
    {
        $config = \Alxarafe\Infrastructure\Persistence\Config::getConfig();

        // If no config or no DB connection -> Allow access (return false)
        if (!$config || empty($config->db) || !\Alxarafe\Infrastructure\Persistence\Database::checkIfDatabaseExists($config->db, true)) {
            return false;
        }

        // If DB exists, check for users table and if it is empty
        try {
            $dsn = "{$config->db->type}:host={$config->db->host};dbname={$config->db->name};charset={$config->db->charset}";
            $pdo = new \PDO($dsn, $config->db->user, $config->db->pass);
            $prefix = $config->db->prefix ?? '';

            // Check if table exists
            $stmt = $pdo->query("SHOW TABLES LIKE '{$prefix}users'");
            if (!$stmt || $stmt->rowCount() === 0) {
                return false;
            }

            // Check if table is empty (Installation mode)
            $stmt = $pdo->query("SELECT COUNT(*) FROM `{$prefix}users` LIMIT 1");
            if ($stmt && (int)$stmt->fetchColumn() === 0) {
                return false;
            }
        } catch (\Exception $e) {
            return false;
        }

        // DB exists and contains users -> Enforce Auth
        return true;
    }

    public function beforeAction(): bool
    {
        // Restore flash messages from session (survive redirects)
        if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['flash_message'])) {
            $type = $_SESSION['flash_type'] ?? 'success';
            if ($type === 'success') {
                Messages::addMessage($_SESSION['flash_message']);
            } elseif ($type === 'danger') {
                Messages::addError($_SESSION['flash_message']);
            } else {
                Messages::addAdvice($_SESSION['flash_message']);
            }
            unset($_SESSION['flash_message'], $_SESSION['flash_type']);
        }

        $this->getPost();

        $this->languages = Trans::getAvailableLanguages();
        $this->themes = Functions::getThemes();
        $this->dbtypes = Database::getDbDrivers();

        // Initialize language only if not already set by dispatcher
        // (Dispatcher applies full cascade: config → user preference → cookie)
        if (!Trans::wasSet()) {
            Trans::setLang(
                \Alxarafe\Infrastructure\Auth\PreferenceResolver::language(
                    \Alxarafe\Infrastructure\Auth\Auth::$user
                )
            );
        }

        $this->checkDatabaseStatus();

        return parent::beforeAction();
    }

    /**
     * Sets $data with the information sent by POST
     *
     * @return void
     */
    private function getPost(): void
    {
        $config = Config::getConfig();
        $this->data = $config ?? new stdClass();

        foreach (Config::getConfigStructure() as $section => $values) {
            if (!isset($this->data->{$section})) {
                $this->data->{$section} = new stdClass();
            }

            if (empty($values)) {
                // Open section — accept any POST key matching 'section.key' pattern
                foreach ($_POST as $postKey => $postValue) {
                    if (str_starts_with($postKey, $section . '.')) {
                        $prop = substr($postKey, strlen($section) + 1);
                        $this->data->{$section}->{$prop} = $postValue;
                    }
                }
            } else {
                foreach ($values as $variable) {
                    $value = Functions::getIfIsset($variable, $this->data->{$section}->{$variable} ?? '');
                    if (!isset($value)) {
                        continue;
                    }
                    $this->data->{$section}->{$variable} = $value;
                }
            }
        }

        $this->db_create = filter_input(INPUT_POST, 'db_create');
    }

    private function checkDatabaseStatus()
    {
        $this->pdo_connection = Database::checkConnection($this->data->db);
        $this->pdo_db_exists = Database::checkIfDatabaseExists($this->data->db);
        if (!$this->pdo_connection) {
            Messages::addAdvice(Trans::_('pdo_connection_error'));
        } elseif (!$this->pdo_db_exists) {
            Messages::addAdvice(Trans::_('pdo_db_connection_error', ['db' => $this->data->db->name]));
        } else {
            // Check if tables are missing
            $migrations = Config::getMigrations();
            if (!empty($migrations)) {
                // Ensure Database (Capsule) is initialized before using models
                static::connectDb($this->data->db);
                try {
                    $migrationModel = new Migration();
                    if (!$migrationModel->exists()) {
                        Messages::addAdvice(Trans::_('pending_migrations_advice'));
                    }
                } catch (\Exception $e) {
                    // Table not found or other DB error - assume migrations needed
                    Messages::addAdvice(Trans::_('pending_migrations_advice'));
                }
            }
        }
    }

    /**
     * The 'index' action: Default action
     *
     * @return bool
     */
    /**
     * Handles the save action.
     * 
     * @return bool
     */
    public function doSave(): bool
    {
        $this->saveRecord();
        // If saveRecord doesn't exit/redirect (e.g. error), fall back to index
        return $this->doIndex();
    }

    public function doIndex(): bool
    {
        $this->addVariable('title', Trans::_('configuration'));

        // Must call privateCore() to trigger the ResourceTrait lifecycle:
        // detectMode → buildConfiguration → setup → handleRequest → renderView
        // renderView() generates and caches the Blade template from getViewDescriptor().
        $this->privateCore();

        return true;
    }

    /**
     * The 'createDatabase' action: Creates the database
     *
     * @return bool
     */
    public function doCreateDatabase(): bool
    {
        if (DemoMode::isReadonlyConfig()) {
            $this->rejectConfigSave();
            return true;
        }

        if (!Database::createDatabaseIfNotExists($this->data->db)) {
            Messages::addError(Trans::_('error_connecting_database', ['db' => $this->data->db->name]));
            return true;
        }
        Messages::addMessage(Trans::_('successful_connection_database', ['db' => $this->data->db->name]));
        return false;
    }

    public function doRunMigrations(): void
    {
        if (DemoMode::isReadonlyConfig()) {
            $this->rejectConfigSave();
            return;
        }

        Functions::httpRedirect(MigrationController::url());
    }



    public function doExit(): void
    {
        Functions::httpRedirect('index.php');
    }

    public function doRegenerate(): bool
    {
        if (DemoMode::isReadonlyConfig() && !empty($_GET['execute'])) {
            // Only block actual regeneration/mutation; allow viewing the page.
            Messages::addError(Trans::_('config_readonly_demo'));
            return true;
        }

        $execute = filter_input(INPUT_GET, 'execute');

        if ($execute) {
            try {
                switch ($execute) {
                    case 'autoload':
                        Functions::exec('composer dump-autoload');
                        Messages::addMessage(Trans::_('autoload_regenerated'));
                        break;
                    case 'cache':
                        // Clear blade and resources cache
                        $count = Functions::recursiveRemove(constant('BASE_PATH') . '/../var/cache/blade');
                        $count += Functions::recursiveRemove(constant('BASE_PATH') . '/../var/cache/resources');
                        Messages::addMessage(Trans::_('cache_cleared', ['count' => $count]));
                        break;
                    case 'full':
                        ModuleManager::regenerate();
                        Messages::addMessage(Trans::_('system_regenerated'));
                        break;
                }
            } catch (\Exception $e) {
                Messages::addError(Trans::_('error_message', ['message' => $e->getMessage()]));
            }
        }

        $this->addVariable('title', Trans::_('system_regeneration'));
        $this->setDefaultTemplate('page/regenerate');
        return true;
    }

    private function getTimezones(): array
    {
        $identifiers = \DateTimeZone::listIdentifiers();
        return array_combine($identifiers, $identifiers);
    }
}
