<?php
declare(strict_types=1); 
namespace Core;

use Core\DB;
use Core\Lib\Utilities\Arr;
use Core\Lib\Utilities\Str;
use Core\Lib\Utilities\ArraySet;
use Core\Traits\HasValidators;
use Core\Traits\HasCasts;

/**
 * Parent class for our models.  Takes functions from DB wrapper and extract 
 * functionality further to make operations easier to use and improve 
 * extendability.
 */
#[\AllowDynamicProperties]
class Model implements \JsonSerializable {
    use HasValidators, HasCasts;

    /** Constant for blacklist. */
    const BLACKLIST = 'blacklist';
    
    /**
     * The instance of the DB class.
     * @var DB
     */
    protected static ?DB $_db = null;
    
    /**
     * The current id.
     * @var int
     */
    public int $id;
    
    /**
     * Names of the properties that had a value when the record was loaded or last 
     * saved.  Used to find out which fields were changed to null.
     * @var array<int, string>
     */
    private array $_storedFields = [];

    /**
     * The name of the model.
     * @var string
     */
    protected string $_modelName;
    
    /**
     * $_softDelete value.
     * @var bool
     */
    protected static bool $_softDelete = false;
    
    /**
     * The name of the table.
     * @var string
     */
    protected static string $_table;
    
    /**
     * Flag to indicate if validation is successful.
     * @var bool
     */
    protected bool $_validates = true;

    /** Constant for whitelist. */
    const WHITELIST = 'whitelist';

    /**
     * Default constructor.
     */
    public function __construct() {
        $this->_modelName = Str::replace(' ', '', Str::ucwords(Str::replace('_',' ', static::$_table)));
        // Properties are already set when a record is loaded from the database.
        if(!$this->isNew()) $this->rememberStoredFields();
        $this->onConstruct();
    }

    /**
     * Called before delete.
     *
     * @return void
     */
    public function afterDelete(): void {}

    /**
     * Called before save.
     *
     * @return void
     */
    public function afterSave(): void {}

    /**
     * Update the object with an associative array.
     *
     * Field filtering, in priority order:
     *   1. An explicit $list passed by the caller (with $assignmentFilter) always wins.
     *   2. Otherwise, if the model declares a whiteList constant, only those fields
     *      are assignable (fail-closed — new columns are rejected by default).
     *   3. Otherwise, if the model declares a blackList constant, those fields are
     *      rejected and everything else is assignable (fail-open).
     *   4. Otherwise, no field filtering (only property_exists still applies).
     *
     * @param array $params Values (e.g. from the request) to assign.
     * @param array $list Explicit fields to white/blacklist; overrides the model's constants.
     * @param string $assignmentFilter self::BLACKLIST or self::WHITELIST for $list.
     * @return self
     */
    public function assign(array $params, array $list = [], string $assignmentFilter = self::BLACKLIST): self {
        // When the caller gives no explicit list, fall back to the model's own
        // declared protections so they are always enforced — not only when a
        // caller remembers to pass them. Prefer an allowlist (fail-closed).
        if (sizeof($list) === 0) {
            if (defined(static::class . '::whiteList')) {
                $list = static::whiteList;
                $assignmentFilter = self::WHITELIST;
            } elseif (defined(static::class . '::blackList')) {
                $list = static::blackList;
                $assignmentFilter = self::BLACKLIST;
            }
        }

        foreach ($params as $key => $val) {
            $allowed = true;
            if (sizeof($list) > 0) {
                $allowed = ($assignmentFilter === self::BLACKLIST)
                    ? !Arr::contains($list, $key)
                    : Arr::contains($list, $key);
            }
            if (property_exists($this, $key) && $allowed) {
                $this->$key = $val;
            }
        }
        return $this;
    }

    /**
     * This runs before delete, needs to return a boolean
     *
     * @return boolean Boolean value depending on results of operation.
     */
    public function beforeDelete(): void {}
    
    /**
     * Called after save.
     *
     * @return void
     */
    public function beforeSave(): void {}

    /**
     * Retrieves number of rows affected or returned by the last query.  This 
     * is a wrapper function for the DB::count function.
     *
     * @return int The number of rows affected or returned by the last query.
     */
    public static function count(): int {
        return static::getDb()->count();
    }

    /**
     * Grab object and if we just need data for smaller result set.
     * 
     * @return object The data associated with an object.
     */
    public function data(): \stdClass {
        // No evidence this function is being called.
        $data = new \stdClass();
        $columns = static::getColumns();
        // Determine column key name based on DB driver
        $columnKey = (isset($columns[0]->Field)) ? 'Field' : 'name';

        (new ArraySet($columns))->each(function($column) use (&$columnName, &$data, &$columnKey) {
            $columnName = $column->{$columnKey};
            $data->{$columnName} = $this->{$columnName};
        });
        return $data;
    }

    /**
     * Wrapper for database delete function.  If not softDelete we set it.
     * If row is set to softDelete we call the database delete function.
     * 
     * @return bool $deleted True if delete operation is successful.  Otherwise, we 
     * return false.
     */
    public function delete(): bool {
        if($this->id == '' || !isset($this->id) || (int)$this->id <= 0) {
            warning("Model::delete called without a valid id on table " . static::$_table);
            return false;
        }

        $this->beforeDelete();
        if(static::$_softDelete) {
            $deleted = $this->update(['deleted' => 1]);
        } else {
            $deleted = static::getDb()->delete(static::$_table, (int)$this->id);
        }
        $this->afterDelete();
        return $deleted;
    }

    /**
     * Gets columns from table.
     * 
     * @return array An array of objects where each one represents a column 
     * from a database table.
     */
    public static function getColumns(): array {
        return static::getDb()->getColumns(static::$_table);
    }

    /**
     * Gets an associative array of field values for insert or updating.  A null 
     * is only included when the field had a value before.  Otherwise, columns 
     * that were not loaded would be erased, and new records would not use the 
     * default values from the database.
     *
     * @return array Associative array of fields from database and values 
     * from model object.
     */
    public function getColumnsForSave(): array {
        $columns = static::getColumns();
        debug("DB columns fetched for " . static::$_table . " (count=" . count($columns) . ")");

        $fields = [];

        // Determine correct column name key
        $columnKey = isset($columns[0]->Field) ? 'Field' : (isset($columns[0]->name) ? 'name' : null);

        if ($columnKey === null) {
            error("Model::getColumnsForSave failed: could not determine column key for table " . static::$_table);
            return [];
        }

        // Does not include properties that were removed with unset.
        $values = get_object_vars($this);

        (new ArraySet($columns))->each(function($column) use (&$columnKey, &$key, &$fields, $values) {
            $key = $column->{$columnKey};
            if (isset($this->{$key})) {
                $fields[$key] = $this->{$key};
            } elseif (Arr::exists($values, $key) && in_array($key, $this->_storedFields, true)) {
                $fields[$key] = null;
            }
        });

        debug("Fields prepared for save on " . static::$_table . " (count=" . count($fields) . ")");
        return $fields;
    }

    /**
     * Returns an instance of the DB class.
     *
     * @return DB $_db The instance of the DB class.
     */
    public static function getDb(): DB {
        if(!self::$_db) {
            self::$_db = DB::getInstance();
        }
        return self::$_db;
    }

    /**
     * Displays error messages when form validation fails.
     *
     * @return array An array that contains a list of items that failed form 
     * validation.
     */
    public function getErrorMessages(): array {
        return $this->errors;
    }

    /**
     * Used to set default fetchStyle param.
     *
     * @param array $params Query params.
     * @return array $params Updated params.
     */
    protected static function _fetchStyleParams(array $params): array{
        if(!isset($params['fetchStyle'])) {
            $params['fetchStyle'] = \PDO::FETCH_CLASS;
        }
        return $params;
    }

    /**
     * Wrapper for the find function that is found in the DB class.
     *
     * @param array $params The values for the query.  They are the fields of 
     * the table in our database.  The default value is an empty array.
     * @return bool|array An array of objects returned from an SQL query.
     */
    public static function find(array $params = []): array|bool {
        $params = static::_fetchStyleParams($params);
        $params = static::_softDeleteParams($params);
        $resultsQuery = static::getDb()->find(static::$_table, $params, static::class);
        if(!$resultsQuery) return [];
        return $resultsQuery;
    }

    /**
     * Retrieves list of all records within a table related to a user.
     *
     * @param int $user_id The user ID.
     * @param array $params Used to build conditions for database query.  The 
     * default value is an empty array.
     * @return array The list of records that is returned from the database.
     */
    public static function findAllByUserId(int $user_id, array $params = []): array {
        $conditions = [
            'conditions' => 'user_id = ?',
            'bind' => [(int)$user_id]
        ];

        // In case you want to add more conditions
        $conditions = Arr::merge($conditions, $params);
        return self::find($conditions);
    }
    
    /**
     * Get result from database by primary key ID.
     *
     * @param int $id The ID of the row we want to retrieve from the database.
     * @return bool|object The row from a database.
     */
    public static function findById(int $id): object|bool {
        return static::findFirst(['conditions'=>"id = ?", 'bind' => [$id]]);
    }

    /**
     * Performs a database query against a specified table using the same 
     * query-building logic as the default find method.
     *
     * This method is useful when querying a different table than the one 
     * defined by the model's static::$_table property (e.g., joining or 
     * selecting from related tables).
     *
     * @param string $table The name of the table to query (can include alias, e.g. 'cart_items AS items').
     * @param array $params The query parameters such as columns, joins, conditions, bind, order, limit, etc.
     * @return array|bool An array of result objects if found, or false/empty array if no results.
     */
    public static function findByTable(string $table, array $params = []): array|bool {
        $params = static::_fetchStyleParams($params);
        $params = static::_softDeleteParams($params);
        $resultsQuery = static::getDb()->find($table, $params, static::class);
        if(!$resultsQuery) return [];
        return $resultsQuery;
    }


    /**
     * Wrapper for the findFirst function that is found in the DB class.
     *
     * @param array $params The values for the query.  They are the fields of 
     * the table in our database.  The default value is an empty array.
     * @return bool|object An array of object returned from an SQL query.
     */
    public static function findFirst(array $params = []): object|bool {
        $params = static::_fetchStyleParams($params);
        $params = static::_softDeleteParams($params);
        $resultQuery = static::getDb()->findFirst(static::$_table, $params,static::class);
        return $resultQuery;
    }

    /**
     * Returns number of records in a table.  A wrapper function for 
     * findTotal function in DB class.
     *
     * @param array $params The values for the query.  They are the fields of 
     * the table in our database.  The default value is an empty array.
     * @return int The number of records in a table.
     */
    public static function findTotal(array $params=[]): int {
        $params = static::_fetchStyleParams($params);
        $params = static::_softDeleteParams($params);
        unset($params['limit']);
        unset($params['offset']);
        return static::getDb()->findTotal(static::$_table, $params);
    }

    /** 
     * Wrapper for database insert function.
     * 
     * @param array $fields The field names and the respective values we will 
     * use to populate a database record.  The default value is an empty array.
     * @return bool Report for whether or not the operation was successful.
     */
    public function insert(array $fields): bool {
        if(empty($fields)) return false;
        if(Arr::exists($fields, 'id')) unset($fields['id']);
        return static::getDb()->insert(static::$_table, $fields);
    }

    /**
     * Checks if an object is a new insertion or an existing record.
     *
     * @return bool Returns true if the record exists.  Otherwise, we 
     * return false.
     */
    public function isNew(): bool {
        return !(isset($this->id) && is_int($this->id) && $this->id > 0);
    }
    
    /**
     * Controls how the model serializes to JSON — json_encode(), API
     * responses, and React data-props all route through this. Declare a
     * `visible` allowlist (preferred, fail-closed) or a `hidden` denylist on
     * the model to keep sensitive columns out of output. Output-side mirror
     * of blackList / whiteList.
     */
    public function jsonSerialize(): mixed {
        $visible = defined(static::class . '::visible') ? static::visible : null;
        $hidden  = defined(static::class . '::hidden')  ? static::hidden  : [];

        // Public properties only (external-scope get_object_vars), so the
        // framework's protected/static internals never reach the client.
        $data = Helper::getObjectProperties($this);

        foreach (array_keys($data) as $key) {
            $drop = $visible !== null
                ? !in_array($key, $visible, true)   // allowlist: keep only listed
                : in_array($key, $hidden, true);     // denylist: drop listed
            if ($drop) unset($data[$key]);
        }
        return $data;
    }

    /**
     * Runs when the object is constructed.
     *
     * @return void
     */
    public function onConstruct(): void {}
    
    /**
     * Populates object with data.
     *
     * @param array|object $result Results from a database query.
     * @return void
     */
    protected function populateObjData(array|object $result): void {
        // No evidence this function is being called.
        foreach($result as $key => $val) {
            $this->$key = $val;
        }
    }

    /**
     * Wrapper for database query function.
     * 
     * @param string $sql The database query we will submit to the database.
     * @param array $bind The values we want to bind in our database query.  
     * The default value is an empty array.
     * @return DB The results of the database query.
     */
    public function query(string $sql, array $bind=[]): DB {
        return static::getDb()->query($sql, $bind);
    }

    /**
     * Checks if results of validation is true or false.  If false, the 
     * $this->_validates boolean instance variable is set to false.  There are 
     * two ways to provide parameters for validation.  You can pass the results 
     * from chaining functions and use just one parameter.  Or you can provide 
     * the value of the field's name attribute, an array of validators, and 
     * a value for how you want the name of the field represented in error 
     * messages.  If this value is not provided then the name attribute is 
     * used in messaging.
     *
     * @param bool|object $param The results of the validation operation or 
     * the name of the field to be tested.
     * @param array $validators An array of validators and any attributes that 
     * affect validation behavior.
     * @param string $fieldName The name of the field to be displayed in the 
     * error message.
     * @return void
     */
    public function runValidation(bool|string $param, array $validators = [], ?string $fieldName = null): void {
        if(!$param && is_bool($param)) {
            $this->_validates = false;
            return;
        }

        if(is_string($param)) {
            if(!$fieldName) $this->fieldName($param);
            else $this->fieldName($fieldName);

            self::parseAttributes($this, $validators);
            $results = $this->validate($this->$param);
            if(!$results) $this->_validates = false;
        }
    }

    /**
     * Records which properties have a value in the database.
     *
     * @return void
     */
    private function rememberStoredFields(): void {
        $values = array_filter(get_object_vars($this), fn($value) => $value !== null);
        $this->_storedFields = array_keys($values);
    }

    /**
     * Wrapper for update and insert functions.  A failed form validation will
     * cause this function to return false.
     * 
     * @return bool True if the update operation is successful.  Otherwise, 
     * we return false.
     */
    public function save(): bool {
        $this->validator();
        $save = false;
        if($this->_validates){
            $this->beforeSave();
            $fields = $this->getColumnsForSave();
            
            // Ensure ID is never passed to SQLite INSERT statements
            if (isset($fields['id'])) {
                unset($fields['id']);
            }

            if($this->isNew()) {
                $save = $this->insert($fields);
                if($save){
                    $this->id = (int) static::getDb()->lastID();
                }
                if (!$save) {
                    debug("Model::save INSERT failed for " . static::$_table);
                }
            } else {
                $save = $this->update($fields);
                if (!$save) {
                    debug("Model::save UPDATE failed for " . static::$_table . " id=" . (int)$this->id);
                }
            }

            if($save){
                $this->rememberStoredFields();
                $this->afterSave();
            }
        }
        return $save;
    }

    /**
     * Adds to the conditions to avoid getting soft deleted rows returned
     *
     * @param array $params Defined parameters to search by.
     * @return array $params parameters with appended conditions for soft 
     * delete.
     */
    protected static function _softDeleteParams(array $params): array {
        if(isset($params['includeDeleted']) && $params['includeDeleted'] == true) return $params;
        if(static::$_softDelete){
            $dbDriver = static::getDb()->getPDO()->getAttribute(\PDO::ATTR_DRIVER_NAME);
            $notEqualOperator = ($dbDriver === 'sqlite') ? "<>" : "!=";
            $deletedCondition = static::$_table . ".deleted {$notEqualOperator} 1";
        
            if(Arr::exists($params, 'conditions')){
                if(Arr::isArray($params['conditions'])){
                    $params['conditions'][] = $deletedCondition;
                } else {
                    $params['conditions'] .= " AND {$deletedCondition}";
                }
            } else {
                $params['conditions'] = $deletedCondition;
            }
        }
        
        return $params;
    }

    /**
     * Projects model rows into a [value => label] options map for form controls.
     *
     * This is the standard source for controls whose options are value/label pairs:
     * select, radio groups, checkbox groups, and datalists in list (non-range) mode.
     * Each row contributes one entry: $row->$valueField => $row->$labelField.
     *
     * NOT for range inputs. A range's min/max/step are numeric params, not a map,
     * and its datalist tick pairs are almost always developer-set literals rather
     * than model rows — so build those inline. Only use toOptions for a range if
     * its tick values are genuinely data-driven, which is rare.
     *
     * The value field should be whatever gets stored/submitted (and matched against
     * on populate); the label field is the display text. For ACLs, both are the
     * name: toOptions('acl', 'acl'). For a typical lookup: toOptions('id', 'name').
     *
     * @param string $valueField Column whose value becomes each option's key (submitted value).
     * @param string $labelField Column whose value becomes each option's label (display text).
     * @param array  $conditions Optional find() conditions (e.g. ['order' => 'name']).
     * @return array [value => label] map ready to hand to a map-fed control.
     */
    public static function toOptions(
        string $valueField,
        string $labelField,
        array $conditions = []
    ): array {
        $rows = static::find($conditions);
        $options = [];

        foreach ($rows as $row) {
            $options[$row->$valueField] = $row->$labelField;
        }

        return $options;
    }

    /**
     * Wrapper for the update function found in the DB class.
     *
     * @param array $fields The value of the fields we want to set for the 
     * database record.  The default value is an empty array.
     * @return bool True if the update operation is successful.  Otherwise, 
     * we return false.
     */
    public function update(array $fields): bool {
        if(empty($fields) || $this->id == '') return false;
        return static::getDb()->update(static::$_table, (int)$this->id, $fields);
    }

    /**
     * Updates one or more rows in this model's underlying table using
     * your framework's params-style conditions.
     *
     * This method delegates to the DB::updateWhere() method and allows
     * you to pass both the fields to update and a parameterized WHERE
     * clause (using `conditions` and `bind` arrays just like find/findFirst).
     *
     * Example:
     * ```php
     * Queue::updateWhere(
     *     ['reserved_at' => date('Y-m-d H:i:s')],
     *     ['conditions' => 'id = ?', 'bind' => [$jobId]]
     * );
     * ```
     *
     * @param array $fields  Associative array of columns to update with their new values.
     *                       Example: ['status' => 'processed', 'attempts' => 3]
     * @param array $params  Query parameters for the WHERE clause.
     *                       Supports:
     *                       - `conditions` (string|array): SQL conditions with placeholders.
     *                       - `bind` (array): Values to bind to placeholders.
     *
     * @return int The number of rows affected by the update.
     */
    public static function updateWhere(array $fields, array $params): int {
        return static::getDb()->updateWhere(static::$_table, $fields, $params);
    }

    /**
     * Getter function for the $_validates boolean instance variable.
     *
     * @return bool $_validates is true if validation is successful and 
     * false if there is a failure.
     */
    public function validationPassed(): bool {
        return $this->_validates;
    }

    /**
     * Function that is called on save.  If validation fails the save function 
     * will not proceed.  This function is just a signature and must be 
     * implemented by models that run form validation because since it is 
     * called from within this class.
     * @return void
     */
    public function validator(): void {}
}