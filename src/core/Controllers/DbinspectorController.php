<?php
declare(strict_types=1);
namespace Core\Controllers;

use Core\Controller;
use Core\Lib\Pagination\Pagination;
use Core\Services\AuthService;
use Core\Services\DatabaseInspectorService as Inspector;
use Core\Session;
use RuntimeException;

/**
 * Read-only database inspector.
 *
 * A separate controller (not actions on AdmindashboardController) so it gets
 * its own ACL entry: "Admin" can have Admindashboard.* without being able to
 * read raw tables. See acl.json.snippet for the "DBInspector" level.
 *
 * Routes (Chappy's /controller/action/params convention):
 *   GET /dbinspector                      -> indexAction       table list
 *   GET /dbinspector/table/{table}        -> tableAction       schema, indexes, FKs, model, migrations
 *   GET /dbinspector/rows/{table}?q=&sort=&dir=&page=
 *                                      -> rowsAction        paginated, masked rows
 *   GET /dbinspector/migrations           -> migrationsAction  ran / pending
 *
 * Don't name this controller after a folder in the project root (e.g.
 * "Database"): /database/migrations is a real directory, so nginx,
 * Apache and `php -S` serve it directly and the router never runs.
 *
 * No POST routes exist, by design. There is nothing to CSRF-protect because
 * nothing here changes state.
 */
class DbinspectorController extends Controller {
    /**
     * Gate every action: feature flag + environment check. ACL has already
     * run by the time we get here (Router checks acl.json before dispatch).
     */
    public function onConstruct(): void {
        $this->view->setLayout('admin');
        if (!Inspector::isEnabled()) {
            redirect('restricted');
            // redirect() returns instead of exiting when APP_ENV=testing.
            // Never fall through to an action when the gate is closed.
            throw new RuntimeException('DB inspector is disabled.');
        }
    }

    /**
     * Table list with estimated rows and sizes.
     */
    public function indexAction(): void {
        $this->audit('index');
        $this->view->tables = Inspector::tables();
        $this->view->driver = Inspector::inspector()->driver();
        $this->view->render('dbinspector.index', true, true);
    }

    /**
     * Schema for one table: columns (masked ones flagged), indexes,
     * foreign keys, owning model, and the migrations that touch it.
     */
    public function tableAction(string $table = ''): void {
        $table = $this->resolveOrBail($table);
        $this->audit('table', $table);

        $inspector = Inspector::inspector();
        $columns = $inspector->columns($table);

        $this->view->table = $table;
        $this->view->columns = $columns;
        $this->view->masked = Inspector::maskedColumns($table, $columns);
        $this->view->indexes = $inspector->indexes($table);
        $this->view->foreignKeys = $inspector->foreignKeys($table);
        $this->view->model = Inspector::modelFor($table);
        $this->view->migrations = Inspector::migrationsFor($table);
        $this->view->tableNames = $this->visibleTableNames();
        $this->view->render('dbinspector.table', true, true);
    }

    /**
     * Paginated row browser. Search hits textual, unmasked columns only;
     * sort is limited to unmasked columns (SearchFilter enforces both).
     */
    public function rowsAction(string $table = ''): void {
        $table = $this->resolveOrBail($table);

        $columns = Inspector::inspector()->columns($table);
        $masked = Inspector::maskedColumns($table, $columns);
        $filter = Inspector::rowFilter($this->request, $columns, $masked);
        $this->audit('rows', $table, $filter->term());

        $pageSize = (int)config('db_inspector.page_size', 25);
        $pagination = Pagination::fromRequest($this->request, $pageSize, Inspector::totalRows($table, $filter))
            ->withFilter($filter);

        $this->view->table = $table;
        $this->view->columns = $columns;
        $this->view->masked = $masked;
        $this->view->filter = $filter;
        $this->view->pagination = $pagination;
        $this->view->rows = Inspector::rows($table, $columns, $masked, $filter, $pagination);
        $this->view->render('dbinspector.rows', true, true);
    }

    /**
     * Ran and pending migrations, with the tables each one touches.
     */
    public function migrationsAction(): void {
        $this->audit('migrations');
        $this->view->migrations = Inspector::migrations();
        $this->view->tableNames = $this->visibleTableNames();
        $this->view->render('dbinspector.migrations', true, true);
    }

    /**
     * Names the views may link to. Foreign keys and migrations can mention
     * excluded tables; those render as plain text, not links.
     *
     * @return list<string>
     */
    private function visibleTableNames(): array {
        return array_map(fn($t) => $t->name, Inspector::tables());
    }

    /**
     * Allow-list gate for the {table} URL segment. Unknown and excluded
     * tables get the same response so the page can't be used to probe
     * which excluded tables exist.
     */
    private function resolveOrBail(string $requested): string {
        $table = Inspector::resolveTable($requested);
        if ($table === null) {
            flashMessage(Session::DANGER, 'Table not found.');
            redirect('dbinspector');
            throw new RuntimeException('DB inspector: table not found.');
        }
        return $table;
    }

    /**
     * Inspection is read-only, but reading still leaves a trail: who looked
     * at which table and what they searched for.
     */
    private function audit(string $action, string $table = '', string $term = ''): void {
        $user = AuthService::currentUser();
        warning(sprintf(
            '[db-inspector] user=%s action=%s table=%s q=%s ip=%s',
            $user->username ?? 'unknown',
            $action,
            $table ?: '-',
            $term !== '' ? json_encode($term) : '-',
            $_SERVER['REMOTE_ADDR'] ?? '-',
        ));
    }
}
