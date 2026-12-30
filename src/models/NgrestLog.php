<?php

namespace luya\admin\models;

use luya\admin\aws\DetailViewActiveWindow;
use luya\admin\Module;
use luya\admin\ngrest\base\NgRestModel;
use luya\admin\ngrest\plugins\SelectRelationActiveQuery;
use luya\behaviors\JsonBehavior;
use luya\helpers\ArrayHelper;
use yii\db\Connection;
use yii\db\Exception;
use yii\db\Expression;
use yii\db\Query;
use yii\helpers\VarDumper;

/**
 * Ngrest Log.
 *
 * @property integer $id
 * @property integer $user_id
 * @property integer $timestamp_create
 * @property string $route
 * @property string $api
 * @property tinyint $is_update
 * @property tinyint $is_insert
 * @property text $attributes_json
 * @property text $attributes_diff_json
 * @property string $pk_value
 * @property string $table_name
 * @property tinyint $is_delete
 *
 * @author Basil Suter <git@nadar.io>
 * @since 3.2.0
 */
class NgrestLog extends NgRestModel
{
    /**
     * @inheritdoc
     */
    public static function tableName()
    {
        return '{{%admin_ngrest_log}}';
    }

    public function init()
    {
        parent::init();

        $this->detachBehavior('LogBehavior');
    }

    public function behaviors()
    {
        return [
            [
                'class' => JsonBehavior::class,
                'attributes' => ['attributes_json', 'attributes_diff_json'],
                'encodeBeforeValidate' => true,
            ]
        ];
    }

    /**
     * @inheritdoc
     */
    public static function ngRestApiEndpoint()
    {
        return 'api-admin-ngrestlog';
    }

    /**
     * @inheritdoc
     */
    public function attributeLabels()
    {
        return [
            'user_id' => Module::t('model_ngrestlog_user_id_label'),
            'timestamp_create' => Module::t('model_ngrestlog_timestamp_create_label'),
            'route' => Module::t('model_ngrestlog_route_label'),
            'api' => Module::t('model_ngrestlog_api_label'),
            'is_update' => Module::t('model_ngrestlog_is_update_label'),
            'is_insert' => Module::t('model_ngrestlog_is_insert_label'),
            'attributes_json' => Module::t('model_ngrestlog_attributes_json_label'),
            'attributes_diff_json' => Module::t('model_ngrestlog_attributes_diff_json_label'),
            'pk_value' => Module::t('model_ngrestlog_pk_value_label'),
            'table_name' => Module::t('model_ngrestlog_table_name_label'),
            'is_delete' => Module::t('model_ngrestlog_is_delete_label'),
        ];
    }

    /**
     * @inheritdoc
     */
    public function rules()
    {
        return [
            [['user_id', 'timestamp_create', 'attributes_json'], 'required'],
            [['user_id', 'timestamp_create'], 'integer'],
            [['is_update', 'is_insert', 'is_delete'], 'boolean'],
            [['attributes_json', 'attributes_diff_json'], 'string', 'max' => 65535],
            [['route', 'api'], 'string', 'max' => 80],
            [['pk_value', 'table_name'], 'string', 'max' => 255],
        ];
    }

    /**
     * @inheritdoc
     */
    public function ngRestAttributeTypes()
    {
        return [
            'user_id' => [
                'class' => SelectRelationActiveQuery::class,
                'query' => $this->getUser(),
                'relation' => 'user',
                'labelField' => 'firstname,lastname'
            ],
            'timestamp_create' => 'datetime',
            'route' => 'text',
            'api' => 'text',
            'is_update' => 'toggleStatus',
            'is_insert' => 'toggleStatus',
            'attributes_json' => 'raw',
            'attributes_diff_json' => 'raw',
            'pk_value' => 'text',
            'table_name' => 'text',
            'is_delete' => 'toggleStatus',
        ];
    }

    public function attributesAttributeDiff($attribute)
    {
        $oldValue = $this->attributes_diff_json[$attribute] ?? null;
        $newValue = $this->attributes_json[$attribute] ?? null;

        if ($oldValue == $newValue) {
            return false;
        }

        return $oldValue;
    }

    /**
     * All spellings of the table of an account class, as they can be in {{$table_name}}.
     *
     * @param Connection $db
     * @param string $userClass
     * @return array
     * @since 5.0.9
     */
    public static function accountTables(Connection $db, $userClass = User::class)
    {
        $table = trim($db->getSchema()->getRawTableName($userClass::tableName()), '`"');
        $names = [$table, preg_replace('/^' . preg_quote($db->tablePrefix, '/') . '/', '%', $table)];
        if ($names[1] === '%admin_user') {
            // from the time before the tables could have a prefix
            $names[] = 'admin_user';
        }

        $spellings = [];
        foreach ($names as $name) {
            array_push($spellings, $name, "{{{$name}}}", "`$name`", "\"$name\"");
        }

        return $spellings;
    }

    /**
     * Remove the login fields of accounts from entries stored by earlier versions, the entries stay.
     *
     * Works in small portions and only changes entries which still hold such a field: it can be stopped and repeated at any time.
     * An entry which can not be read or written stays as it is, for example because the database once cut it off.
     *
     * @param Connection|null $db The database of the log, by default the one of this model.
     * @param string $userClass Your own user class: only the entries of its table and its API are cleaned then, with its own {{User::LOGIN_FIELDS}} too.
     * @return array The number of changed entries, and the ID and column of each value left as it is.
     * @since 5.0.9
     */
    public static function removeLoginFields(?Connection $db = null, $userClass = User::class)
    {
        $db = $db ?: static::getDb();
        $tables = static::accountTables($db, $userClass);
        $standard = [User::ngRestApiEndpoint(), ApiUser::ngRestApiEndpoint()];
        $apis = $userClass === User::class ? $standard : [$userClass::ngRestApiEndpoint()];
        if (!in_array('admin_user', $tables, true)) {
            // a class with a table of its own may have inherited the API, which belongs to the accounts of the admin
            $apis = array_diff($apis, $standard);
        }
        $entries = (new Query())
            ->select(['id', 'attributes_json', 'attributes_diff_json'])
            ->from(static::tableName())
            // the oldest entries have no table name
            ->where(['or', ['table_name' => $tables], ['table_name' => [null, ''], 'api' => $apis]])
            ->orderBy(['id' => SORT_ASC]);
        // MySQL takes "A" for "a", but every character counts here
        $isUnchanged = $db->getDriverName() === 'mysql' ? 'CONVERT([[%1$s]] USING utf8mb4) COLLATE utf8mb4_bin = :%1$s' : '[[%1$s]] = :%1$s';
        // SQLite only waits for another run if the transaction does not start with reading this
        $db->getTableSchema(static::tableName());
        $fields = $userClass::loginFields();
        $changed = $lastId = $tries = 0;
        $size = 100;
        $left = [];

        while ($rows = (clone $entries)->andWhere(['>', 'id', $lastId])->limit($size)->all($db)) {
            $unreadable = $missed = [];
            try {
                $changed += $db->transaction(function () use ($db, $rows, $fields, $isUnchanged, &$unreadable, &$missed) {
                    $done = 0;
                    foreach ($rows as $row) {
                        $clean = [];
                        $where = ['and', ['id' => $row['id']]];
                        foreach (['attributes_json', 'attributes_diff_json'] as $column) {
                            $value = self::withoutFields($row[$column], $fields);
                            if ($value === false) {
                                $unreadable[] = "{$row['id']} $column";
                            } elseif ($value !== $row[$column]) {
                                $clean[$column] = $value;
                                $where[] = new Expression(sprintf($isUnchanged, $column), [":$column" => $row[$column]]);
                            }
                        }
                        if ($clean) {
                            $missed[] = "{$row['id']} " . implode(', ', array_keys($clean));
                            if ($db->createCommand()->update(static::tableName(), $clean, $where)->execute()) {
                                array_pop($missed);
                                $done++;
                            }
                        }
                    }

                    return $done;
                });
            } catch (Exception $e) {
                // only the code, the message holds the values
                $missed = [(end($missed) ?: $rows[0]['id']) . " (database error {$e->getCode()})"];
            }

            // changed by somebody else since it was read, or refused by the database: again one by one, but not forever
            if ($missed && ($size > 1 || ++$tries < 4)) {
                $size = 1;
                continue;
            }

            $left = array_merge($left, $unreadable, $missed);
            $lastId = end($rows)['id'];
            $size = min(100, $size * 2);
            $tries = 0;
        }

        return [$changed, $left];
    }

    /**
     * Cut fields out of the outermost object of a json. All other bytes stay as they are, so the rest always fits back into its column.
     *
     * @param string|null $json
     * @param array $fields
     * @return string|null|false False if it is not readable.
     */
    private static function withoutFields($json, array $fields)
    {
        $data = json_decode((string) $json);

        if (!$data instanceof \stdClass) {
            // nothing stored
            return in_array($json, [null, '', 'null', '[]'], true) ? $json : false;
        }

        if (!array_intersect_key(get_object_vars($data), array_flip($fields))) {
            return $json;
        }

        // the members as they are written: a name, and a text, an object or list, or anything else up to the next one
        $text = '"(?:[^"\\\\]++|\\\\.)*+"';
        preg_match_all("/($text)\\s*:\\s*(?:$text|([{\\[](?:[^\"{}\\[\\]]++|$text|(?2))*+[}\\]])|[^,}]+)/", $json, $members, PREG_SET_ORDER);
        $kept = array_filter($members ?: [], fn ($member) => !in_array(json_decode($member[1]), $fields, true));
        $clean = '{' . implode(',', array_column($kept, 0)) . '}';

        foreach ($fields as $field) {
            unset($data->$field);
        }

        // never store anything else than the same values
        return json_decode($clean) == $data ? $clean : false;
    }

    /**
     * @inheritdoc
     */
    public function ngRestScopes()
    {
        return [
            ['list', ['user_id', 'timestamp_create', 'route', 'api', 'pk_value', 'table_name']],
            ['delete', true],
        ];
    }

    /**
     * @inheritdoc
     */
    public function ngRestActiveWindows()
    {
        return [
            [
                'class' => DetailViewActiveWindow::class,
                'attributes' => [
                    [
                        'attribute' => 'user_id',
                        'value' => fn ($model) => $model->user->email
                    ],
                    'timestamp_create:datetime',
                    'route',
                    'api',
                    [
                        'attribute' => 'attributes_json',
                        'value' => fn ($model) => is_array($model->attributes_json) ? VarDumper::dumpAsString(ArrayHelper::coverSensitiveValues($model->attributes_json)) : $model->attributes_json
                    ],
                    [
                        'attribute' => 'attributes_diff_json',
                        'value' => fn ($model) => is_array($model->attributes_diff_json) ? VarDumper::dumpAsString(ArrayHelper::coverSensitiveValues($model->attributes_diff_json)) : $model->attributes_diff_json
                    ],
                    'table_name:raw',
                    'pk_value:raw',
                    'is_updated:boolean',
                    'is_insert:boolean',
                    'is_delete:boolean',
                ]
            ],
        ];
    }

    /**
     * Get User
     *
     * @return User
     */
    public function getUser()
    {
        return $this->hasOne(User::class, ['id' => 'user_id']);
    }

    /**
     * {@inheritDoc}
     */
    public function ngRestExport()
    {
        return [
            'timestamp_create' => 'datetime',
            'is_update' => 'boolean',
            'is_insert' => 'boolean',
            'is_delete' => 'boolean',
        ];
    }
}
