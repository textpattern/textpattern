<?php

/*
 * Textpattern Content Management System
 * http://textpattern.com
 *
 * Copyright (C) 2019 The Textpattern Development Team
 *
 * This file is part of Textpattern.
 *
 * Textpattern is free software; you can redistribute it and/or
 * modify it under the terms of the GNU General Public License
 * as published by the Free Software Foundation, version 2.
 *
 * Textpattern is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Textpattern. If not, see <http://www.gnu.org/licenses/>.
 */

/**
 * A custom field.
 *
 * @since   5.0.0
 * @package CustomField
 */

namespace Textpattern\Meta;

class Field
{
    /**
     * Meta field definition.
     *
     * @var array
     */
    protected $definition = null;

    /**
     * Renderer definition.
     *
     * @var array
     */
    protected $dataType = array();

    /**
     * Content type.
     *
     * @var array
     */
    protected $contentType = null;

    /**
     * Options.
     *
     * @var array
     */
    protected $options = array();

    /**
     * SQL query used to populate query-backed renderer options.
     *
     * @var string
     */
    protected $optionQuery = '';

    /**
     * Field content.
     *
     * @var array
     */
    protected $content = null;

    /**
     * Default value(s).
     *
     * @var string|array
     */
    protected $default = null;

    /**
     * Meta field columns in the database.
     *
     * @var array
     */
    protected $properties = array();

    /**
     * Crude namespacing to help avoid field collisions with built-in vars.
     *
     * @var string
     */
    protected $labelPfx = 'txpcf_';

    /**
     * Crude namespacing for help / txp_lang strings to void collisions.
     *
     * @var string
     */
    protected $helpPfx = 'txphlp_';

    /**
     * Crude namespacing for inline help / txp_lang strings to void collisions.
     *
     * @var string
     */
    protected $inlineHelpPfx = 'instructions_';

    /**
     * Crude namespacing for option / txp_lang strings to void collisions.
     *
     * @var string
     */
    protected $optionPfx = 'txpopt_';

    /**
     * Language designator currently in use.
     *
     * @var string
     */
    protected $lang = '';

    /**
     * Return status message holder.
     *
     * @todo Use a dedicated message store / throw exceptions?
     *
     * @var array
     */
    protected $message = array();

    /**
     * Constructor for the field.
     *
     * If passed nothing, an empty field is created ready for population.
     *
     * If passed an id/name, the database is searched for a match and the
     * corresponding record returned if it exists. This facilitates
     * updates to the record.
     *
     * @param mixed $idName The numeric id or array(name, type) of the field to load
     */

    public function __construct($idName = null)
    {
        global $prefs;
        static $out = null;

        $this->properties = array(
            'id',
            'name',
            'data_type',
            'render',
            'family',
            'textfilter',
            'delimiter',
            'created',
            'modified',
            'expires',
        );

        if (TXPINTERFACE === 'admin') {
            $this->lang = get_pref('language_ui', TEXTPATTERN_DEFAULT_LANG);
        } else {
            $this->lang = get_pref('language', TEXTPATTERN_DEFAULT_LANG);
        }

        if ($idName) {
            $this->loadField($idName)
                ->loadOptions()
                ->loadTitles();

            if (is_int($idName)) {
                $this->loadContent();
            }
        }
    }

    /**
     * Set the meta information for the given field from the DB. Chainable.
     *
     * @param mixed $idName The numeric id or array(name, type) of the field to load
     * @param bool  $force  true = always fetch the data from the database, false = use cached value
     */

    public function loadField($idName = null, $force = false)
    {
        if (!$this->definition || $force) {
            if ($idName) {
                if (is_numeric($idName)) {
                    assert_int($idName);
                    $clause = "id = $idName";

                    $this->definition = safe_row(
                        "`" . implode("`,`", $this->properties) . "`",
                        'txp_meta',
                        $clause
                    );
                } else {
                    foreach ($idName as $key => $value) {
                        if (in_array($key, $this->properties)) {
                            $this->definition[$key] = $value;
                        }
                    }
                }

                if (!is_array($this->definition)) {
                    $this->definition = array();
                }

                $this->definition += array(
                    'id'           => 0,
                    'name'         => '',
                    'data_type'    => 'varchar',
                    'render'       => 'textInput',
                    'family'       => null,
                    'textfilter'   => null,
                    'delimiter'    => null,
                );

                $renderers = \Txp::get('\Textpattern\Meta\DataType')->getRenderers();
                $renderer = isset($this->definition['render']) ? $this->definition['render'] : null;

                // @todo what if the type isn't in the list? Choose a default type? Throw an exception?
                if ($renderer !== null && isset($renderers[$renderer])) {
                    $this->dataType = $renderers[$renderer];
                }
            }
        }

        return $this;
    }

    /**
     * Set the content for this field from the DB. Chainable.
     *
     * @param array  $ref   Content identifier from which to load the value
     * @param bool   $force true = always fetch the data from the database, false = use cached value
     * @todo txp_section doesn't have an ID field so it can't be referenced yet.
     *       Either add an ID (preferred), or relax the content_id field of meta_value tables to be varchar,
     *       which would imply all refs to meta_id or id be sanitised as they won't be using assert_int().
     */

    public function loadContent($ref = array(), $force = false)
    {
        global $event;

        if ($this->content === null || (count($this->content) === 1 && isset($this->content[0]) && $this->content[0] === null) || $force) {
            $fieldCol = $this->getValueField();
            list($ref, $type) = ($ref ? (array)$ref : array()) + array(null, null);
            $type = isset($type) ? intval($type) : 0;
            $dataTypes = \Txp::get('\Textpattern\Meta\DataType')->getDataTypes();
            $storageType = $dataTypes[$this->definition['data_type']]['type'];

            $content = safe_rows(
                'content_id, value_id, '. $fieldCol,
                'txp_meta_value_'.$storageType,
                "meta_id = '" . $this->definition['id'] . "' AND (content_id = -1" . ($ref === null ? '' : " OR table_id = $type AND content_id = '" .$ref. "'") . ")"
            );

            // content_id values with index="-1" contain 'default' entries that need removing.
            foreach ($content as $idx => $row) {
                if ($row['content_id'] == '-1') {
                    $this->default = $row[$fieldCol];
                    unset($content[$idx]);
                    continue;
                }

                $content[$idx]['label'] = gTxt($this->getOptionReference($this->definition['id'], $row['value_id']));
            }

            // @Todo What if the value needs to be 0 or empty?
            // @Todo The default value shows up selected (on either new content or those loaded for editing)
            //       BUT it's not actually stored in the DB until the content is saved. So until it's saved
            //       it _looks_ like the record has that CF value, but it actually doesn't. How to get round
            //       this so it's obvious the value is a default and not actually there until it's saved?
            //       Placeholder? Brackets?
            if (!$content) {
                $content = isset($this->definition['delimiter']) ? do_list($this->default, $this->definition['delimiter']) : (array)$this->default;
            }

            $this->content = $content;
        }

        return $this;
    }

    /**
     * Retrieve any options for this field from the DB. Chainable.
     *
     * @param bool   $force true = always fetch the data from the database, false = use cached value
     * @param array  $context Values available to `{field:name}` placeholders
     */

    public function loadOptions($force = false, $context = null)
    {
        if (!$this->options || $force) {
            $this->options = array();
            $hasOptions = !empty($this->dataType['options']);
            $hasQuery = false;

            if ($hasOptions) {
                $query = isset($this->definition['option_query']) ?
                    trim((string)$this->definition['option_query']) :
                    safe_field(
                        'name',
                        'txp_meta_options',
                        "meta_id = '" . $this->definition['id'] . "' AND type = 'query'"
                    );

                if ($query !== false) {
//                    $query = html_entity_decode($query, ENT_QUOTES, 'UTF-8');
                    $this->optionQuery = trim($query);
                    $tables = \Txp::get('\Textpattern\Meta\ContentType')->getTableColumnMap();
                    $tableIds = array_column($tables, 'key', 'table');

                    if ($query !== '' && is_array($context)) {
                        $query = preg_replace_callback(
                            '/\{([A-Za-z0-9_]*)\.([A-Za-z_][A-Za-z0-9_]*)\}/',
                            function ($match) use ($context, $tableIds) {
                                if ($match[1] === '') {
                                    $key = $match[2];
                                    $value = array_key_exists($key, $context) ? $context[$key] : null;

                                    if (is_array($value)) {
                                        $value = implode(',', $value);
                                    }

                                    return $value === null ? 'NULL' : "'" . doSlash((string)$value) . "'";
                                }
                                if (!isset($tableIds[$match[1]])) {
                                    return 'NULL';
                                }
                                $aliases = buildCustomSql(getCustomFields($tableIds[$match[1]], null, null));

                                return isset($aliases['columns'][$match[2]]) ?
                                    $aliases['columns'][$match[2]] :
                                    $match[1] . '.' . $match[2];
                            },
                            $query
                        );

                        $query = preg_replace('/\{([A-Za-z_][A-Za-z0-9_]*)\}/', PFX.'$1 AS $1', $query);//dmp($query);

                        if ($rows = getRows($query)) {
                            foreach ($rows as $idx => $row) {
                                if (!array_key_exists('value', $row) || !array_key_exists('label', $row)) {
                                    continue;
                                }

                                $this->options[] = array(
                                    'value_id' => $idx,
                                    'name'     => (string)$row['value'],
                                    'label'    => $row['label'] === null ? (string)$row['value'] : (string)$row['label'],
                                );
                            }
                        }
                    }
                } else {
                    $dataTypes = \Txp::get('\Textpattern\Meta\DataType')->getDataTypes();
                    $storageType = $dataTypes[$this->definition['data_type']]['type'];
                    $this->options = safe_rows(
                        'value_id, value AS name',
                        'txp_meta_value_'.$storageType,
                        "table_id = 0 AND meta_id = '" . $this->definition['id'] . "' AND content_id = 0 ORDER BY value_id"
                    );
    /*
                    if (!$this->options) {
                        $this->options = safe_rows(
                            'ordinal AS value_id, name',
                            'txp_meta_options',
                            "meta_id='" . $this->definition['id'] . "' AND type='option' ORDER BY ordinal"
                        );
                    }
    */
                    // Find the labels and add them to the structure.
                    foreach ($this->options as $idx => $row) {
                        $this->options[$idx]['label'] = gTxt($this->getOptionReference($this->definition['id'], $row['value_id']));
                    }
                }
            }

        }

        return $this;
    }

    /**
     * Retrieve the titles for the current (or given) language. Chainable.
     *
     * @param  string  $lang  Language designator.
     *                        If omitted, uses user/site lang depending on where this method is called from
     * @param  boolean $force true = always fetch the data from the database, false = use cached value
     */
    public function loadTitles($lang = '', $force = false)
    {
        if (empty($lang)) {
            $lang = $this->lang;
        }

        if (!isset($this->definition['title'][$lang]) || $force) {
            $userlang = TXPINTERFACE == 'admin' ? get_pref('language_ui', LANG) : LANG;
            $label = $this->getLabelReference($this->definition['id'], 0);
            $this->definition['title'][$lang] = $lang == $userlang ? gTxt($label) : safe_field('data', 'txp_lang', "name = '" . doSlash($label) . "' AND lang = '" . doSlash($lang) . "'");
        }

        return $this;
    }

    /**
     * Write default and option values to the field's value table.
     */

    private function saveFieldValues($id, $tableName, $data, $hasTextfilter, $language, $dataType)
    {
        if (array_key_exists('option_query', $data)) {
            safe_delete('txp_meta_options', "meta_id = $id AND type = 'query'");

            $query = trim((string)$data['option_query']);
            if ($query !== '') {
                $query = str_replace(array("\r\n", "\r"), "\n", $query);
                safe_query(
                    'INSERT INTO '.safe_pfx('txp_meta_options').
                    ' (meta_id, type, name, ordinal) '.
                    "VALUES ($id, 'query', '$query', 0)"
                );
            }
        }

        if (array_key_exists('default', $data)) {
            $default = $data['default'];

            if ($dataType === 'datetime') {
                $default = str_replace('T', ' ', $default);
            }

            $valueField = $hasTextfilter ? 'value_raw' : 'value';
            $defaultValue = ($default === '' || $default === '0000-00-00 00:00:00')
                ? 'DEFAULT'
                : doQuote($default);

            safe_query(
                'INSERT INTO '.safe_pfx($tableName).
                ' (table_id, meta_id, content_id, value_id, `'.$valueField.'`) '.
                "VALUES (0, $id, -1, 0, $defaultValue) ".
                'ON DUPLICATE KEY UPDATE `'.$valueField.'` = '.$defaultValue
            );
        }

        if (array_key_exists('options', $data)) {
            safe_delete($tableName, "table_id = 0 AND meta_id = $id AND content_id = 0");
            $insertList = array();
            $optionLabels = array();

            $optionValues = isset($data['options']['value']) && is_array($data['options']['value'])
                ? $data['options']['value']
                : array();
            $labels = isset($data['options']['label']) && is_array($data['options']['label'])
                ? $data['options']['label']
                : array();

            foreach ($optionValues as $valueId => $value) {
                if (!ctype_digit((string)$valueId) || !is_scalar($value) || trim((string)$value) === '') {
                    continue;
                }

                $valueId = (int)$valueId;
                $value = (string)$value;

                if ($dataType === 'datetime') {
                    $value = str_replace('T', ' ', $value);
                }

                $label = isset($labels[$valueId]) && is_scalar($labels[$valueId]) && $labels[$valueId] !== ''
                    ? (string)$labels[$valueId]
                    : $value;
                $insertList[] = "(0, $id, 0, ".intval($valueId).", '$value')";
                $optionLabels[$valueId] = $label;
            }

            if ($insertList) {
                safe_query(
                    'INSERT INTO '.safe_pfx($tableName).
                    ' (table_id, meta_id, content_id, value_id, value) VALUES '.implode(',', $insertList)
                );
            }

            foreach ($optionLabels as $valueId => $label) {
                $reference = $this->getOptionReference($id, $valueId);

                safe_upsert(
                    'txp_lang',
                    array(
                        'data'  => $label,
                        'event' => 'common',
                        'owner' => 'custom_field',
                    ),
                    array(
                        'name'  => $reference,
                        'lang'  => $language,
                    )
                );
            }
        }
    }

    /**
     * Save the meta information defining this field.
     *
     * @param array $data Name-value tuples for the data to store against each field
     * @return  string Outcome message
     */

    public function save($data = array())
    {
        global $txp_user, $txpnow;

        $writeDefault = array_key_exists('default', $data);
        $writeOptions = array_key_exists('options', $data);

        if (($writeDefault && !is_scalar($data['default'])) ||
            ($writeOptions && !is_array($data['options']))) {
            $this->message = array(gTxt('meta_save_failed'), E_ERROR);

            return $this->message;
        }

        $data = doSlash($data);
        extract($data);
        $default = isset($default) ? $default : '';
        $options = isset($options) ? $options : '';
        $option_query = isset($option_query) ? (string)$option_query : '';
//        $option_query = html_entity_decode($option_query, ENT_QUOTES, 'UTF-8');
        $option_query_present = array_key_exists('option_query', $data);

        $id = isset($id) ? intval($id) : 0;
        $table_prefix = 'txp_meta_value_';
        $sqlnow = safe_strftime('%Y-%m-%d %H:%M:%S', $txpnow);
        $dataTypeObj = \Txp::get('\Textpattern\Meta\DataType');
        $data_types = $dataTypeObj->getDataTypes();
        $render_types = $dataTypeObj->getRenderers();
        $this->set($data);

        if (!empty($reset_time)) {
            $created = $sqlnow;
        }

        if (!empty($expire_now)) {
            $expires = $sqlnow;
        }

        // @todo Possibly validate this.
        $thisLang = get_pref('language_ui', TEXTPATTERN_DEFAULT_LANG);

        // doSlash() done later.
        $help = ps('help');
        $inlineHelp = ps('inline_help');
    /*
        TODO: constraints for data_type, etc
        $constraints = array(
            'category' => new CategoryConstraint($varray['category'], array('type' => 'meta'))
        );
    */
        $constraints = array();
        if ($render === 'virtual') {
            $render = 'textArea';
            $data_type = isset($data_type) && $data_type !== 'varchar' ? $data_type : 'virtual';
        }

        $renderer_type = isset($render_types[$render]) ? $render_types[$render] : $render_types['textInput'];
        $data_type = isset($data_type) && $data_type !== '' ? $data_type : $dataTypeObj->getDefaultType($render);
        $textfilter = isset($textfilter) ? $textfilter : null;

        if ($option_query_present) {
            $option_query = trim($option_query);

            if ($option_query !== '' &&
                (!preg_match('/\A\s*SELECT\b/i', $option_query) ||
                preg_match('/[;]/', $option_query) ||
                preg_match('/\b(INTO\s+(OUTFILE|DUMPFILE)|FOR\s+UPDATE|LOCK\s+IN\s+SHARE\s+MODE)\b/i', $option_query))) {
                $this->message = array(gTxt('meta_save_failed'), E_ERROR);

                return $this->message;
            }
        }

        if (!is_string($data_type) || !isset($data_types[$data_type])) {
            $this->message = array(gTxt('meta_save_failed'), E_ERROR);

            return $this->message;
        }

        $storage_type = $data_types[$data_type]['type'];
        $data_type_size = $data_types[$data_type]['size'];
        $has_textfilter = (in_array($data_type, array('varchar', 'text'), true)
            && $textfilter !== null
            && $textfilter !== ''
            && !empty($renderer_type['textfilter']));
        $has_delimiter = ($data_type !== 'virtual' && $delimiter !== '' && !empty($renderer_type['delimited']));

        callback_event_ref('meta_ui', 'validate_save', 0, $this->definition, $constraints);
        $validator = new \Textpattern\Validator\Validator($constraints);

        if ($name === '') {
            $name = $labelStr;
        }

        $name = $this->sanitizeName($name);

        if ($validator->validate()) {
            try {
                safe_query('START TRANSACTION');

                $table_name = $table_prefix . $storage_type;
                $txf = ($has_textfilter ? "$textfilter" : "NULL");
                $dlm = ($has_delimiter ? "'$delimiter'" : "NULL");

                if ($id) {
                    $data_orig = safe_row('name, render, data_type', 'txp_meta', "id = $id");

                    $ok = $data_orig ? safe_update('txp_meta',
                        "name        = '$name',
                        data_type    = '$data_type',
                        render       = '$render',
                        family       = '$family',
                        textfilter   = $txf,
                        delimiter    = $dlm,
                        modified     = '$sqlnow',
                        created      = ". ($created ? "'$created'" : 'NULL') . ",
                        expires      = ". ($expires ? "'$expires'" : 'NULL'),
                        "id = $id"
                    ) : false;
                } else {
                    $ok = safe_insert('txp_meta',
                        "name        = '$name',
                        data_type    = '$data_type',
                        render       = '$render',
                        family       = '$family',
                        textfilter   = $txf,
                        delimiter    = $dlm,
                        modified     = '$sqlnow',
                        created      = ". ($created ? "'$created'" : 'NULL') . ",
                        expires      = ". ($expires ? "'$expires'" : 'NULL')
                    );
                }

                if ($ok) {
                    list($name_orig, $render_orig) = array(
                        isset($data_orig['name']) ? $data_orig['name'] : $name,
                        isset($data_orig['render']) ? $data_orig['render'] : $render,
                    );
                    $data_type_orig = $renderer_type;

                    if (!safe_exists($table_name)) {
                        // Create destination table if required.
                        $coltype = $storage_type;
                        $colsize = $data_type_size;
                        $colspec = $coltype . ($colsize === null ? '' : '(' . $colsize . ')');

                        $table_def = "table_id tinyint(4) NOT NULL DEFAULT 0,
                            meta_id int(12) NOT NULL DEFAULT 0,
                            content_id int(12) NOT NULL DEFAULT 0,
                            value_id tinyint(4) NULL DEFAULT 0,
                            " . ( $has_textfilter ? 'value_raw ' . $colspec . ' DEFAULT NULL,' : '') . "
                            value " . $colspec . " DEFAULT NULL,
                            UNIQUE KEY (table_id,meta_id,content_id,value_id)";

                        safe_create($table_name, $table_def);
                    }

                    $content_types = array_filter(array_map('intval', ps('content_types')));
                    $cTypes = implode(',', $content_types);

                    if ($id) {
                        $data_type_orig = isset($render_types[$render_orig]) ? $render_types[$render_orig] : $renderer_type;
                        $old_data_type = $data_orig['data_type'];
                        $old_storage_type = isset($data_types[$old_data_type])
                            ? $data_types[$old_data_type]['type']
                            : $old_data_type;
                        $table_name_orig = $table_prefix . $old_storage_type;
                        // Remove any content from tables of types no longer associated with this field.
                        if ($content_types) {
                            $idSelect = 'SELECT table_id, content_id FROM '.PFX."txp_meta_registry WHERE type_id IN ($cTypes)";
                            safe_delete($table_name_orig, "meta_id = $id AND table_id != 0 AND (table_id, content_id) NOT IN ($idSelect)");
                        } else {
                            safe_delete($table_name_orig, "meta_id = $id AND table_id != 0");
                        }

                        $out_types = $content_types ? "type_id NOT IN ($cTypes)" : '1';
                        safe_delete('txp_meta_fieldsets', "meta_id = $id AND $out_types");

                        if ($table_name_orig !== $table_name) {
                            $has_textfilter_orig = (in_array($old_data_type, array('varchar', 'text'), true)
                                && isset($render_types[$render_orig])
                                && !empty($data_type_orig['textfilter']));
                            $migrationColumns = 'table_id, meta_id, content_id, value_id, value';
                            $migrationValues = 'table_id, meta_id, content_id, value_id, value';

                            if ($has_textfilter) {
                                $migrationColumns .= ', value_raw';
                                $rawValue = $has_textfilter_orig ? 'value_raw' : 'value';
                                // Option rows store their values in `value`, never `value_raw`.
                                $migrationValues .= ", CASE WHEN content_id = 0 THEN NULL ELSE $rawValue END";
                            }

                            $sql = "INSERT IGNORE INTO `" . safe_pfx($table_name) . "`
                                ($migrationColumns)
                                SELECT $migrationValues
                                    FROM " . safe_pfx($table_name_orig) . "
                                    WHERE meta_id = $id;";
                            safe_query($sql);

                            $sql = "DELETE FROM `" . safe_pfx($table_name_orig) . "` WHERE meta_id = $id";
                            safe_query($sql);
                        }
                    } else {
                        $id = (int)$ok;
                    }

                    if ($content_types) {
                        $values = array();
                        foreach ($content_types as $ct) {
                            $values[] = "($ct, $id)";
                        }

                        safe_query('INSERT IGNORE INTO ' . safe_pfx('txp_meta_fieldsets') . ' (type_id, meta_id) VALUES ' . implode(',', $values));
                    }

                    $valueData = array();

                    if ($writeDefault) {
                        $valueData['default'] = $default;
                    }

                    if ($writeOptions && !$option_query_present && !empty($renderer_type['options'])) {
                        $valueData['options'] = $options;
                    } elseif (empty($renderer_type['options']) && !empty($data_type_orig['options'])) {
                        $valueData['options'] = array();
                    } elseif ($option_query_present && !empty($renderer_type['options'])) {
                        $valueData['options'] = array();
                    }

                    if ($option_query_present) {
                        $valueData['option_query'] = $option_query;
                    } else {
                        $valueData['option_query'] = '';
                    }

                    $this->saveFieldValues($id, $table_name, $valueData, $has_textfilter, $thisLang, $data_type);

                    // Iterate over newly inserted rows and run them through the textfilter if desired.
                    if ($has_textfilter) {
                        $rows = safe_rows('content_id, value_id, value_raw', $table_name, "meta_id = $id AND content_id <> 0");

                        foreach ($rows as $row) {
                            $filtered = \Txp::get('Textpattern\Textfilter\Registry')->filter(
                                $textfilter,
                                $row['value_raw'],
                                array(
                                    'field'   => 'value_raw',
                                    'options' => array('lite' => false),
                                    'data'    => $data
                                )
                            );

                            safe_update(
                                $table_name,
                                "value = '" . doSlash($filtered) . "'",
                                "meta_id = $id
                                    AND content_id = '" . doSlash($row['content_id']) . "'
                                    AND value_id = '" . doSlash($row['value_id']) . "'"
                            );
                        }
                    }

                    // Add label to Textpack.
                    $label_reference = $this->getLabelReference($id, 0);
                    $done = safe_upsert(
                        'txp_lang',
                        array(
                            'data'  => $labelStr,
                            'event' => 'common',
                            'owner' => 'custom_field',
                        ),
                        array(
                            'name'  => $label_reference,
                            'lang'  => $thisLang,
                        )
                    );

                    // Add help to Textpack.
                    $help_reference = $this->getHelpReference($id, 0);
                    $inline_help_reference = $this->getHelpReference($id, 0, 'inline');
                    $done = safe_upsert(
                        'txp_lang',
                        array(
                            'data'  => $help,
                            'event' => 'common',
                            'owner' => 'custom_field',
                        ),
                        array(
                            'name'  => $help_reference,
                            'lang'  => $thisLang,
                        )
                    );

                    $done = safe_upsert(
                        'txp_lang',
                        array(
                            'data'  => $inlineHelp,
                            'event' => 'common',
                            'owner' => 'custom_field',
                        ),
                        array(
                            'name'  => $inline_help_reference,
                            'lang'  => $thisLang,
                        )
                    );

                    // Let plugins chime in.
                    // Note that this is _before_ the transaction is committed so plugins
                    // have the power to bail out of the entire save process.
                    $payload = compact(
                        'id',
                        'name',
                        'name_orig',
                        'labelStr',
                        'content_types',
                        'render',
                        'render_orig',
                        'options',
                        'default',
                        'option_query',
                        'family',
                        'textfilter',
                        'delimiter',
                        'created',
                        'modified',
                        'expires'
                    );

                    $ret = callback_event('meta_saved', '', false, $payload);

                    if ($ret !== '') {
                        safe_query('ROLLBACK');
                        $this->message = array(gTxt('meta_save_failed'), E_ERROR);
                    } else {
                        // Update lastmod due to link feeds and commit the transaction.
                        update_lastmod();
                        safe_query('COMMIT');
                        $this->message = gTxt(($id ? 'meta_updated' : 'meta_created'), array('{name}' => doStrip($name)));
                    }
                } else {
                    safe_query('ROLLBACK');
                    $this->message = array(gTxt('meta_save_failed'), E_ERROR);
                }
            } catch (\DatabaseException $e) {
                safe_query('ROLLBACK');
                $this->message = array(gTxt('meta_save_failed'), E_ERROR);
            }
        } else {
            $this->message = array(gTxt('meta_save_failed'), E_ERROR);
        }

        return $this->message;
    }

    /**
     * Remove a field and its associated labels/help.
     *
     * @return bool Deletion success/failure (true/false)
     */

    public function delete()
    {
        $this_id = $this->get('id');
        $labelRefs[] = $this->getLabelReference($this_id, 0);
        $labelRefs[] = $this->getHelpReference($this_id, 0);
        $labelRefs[] = $this->getHelpReference($this_id, 0, 'inline');
        $langClause = 'name IN (' . join(',', quote_list($labelRefs)) . ')';

        // @todo Transaction/rollback?
        $dataTypes = \Txp::get('\Textpattern\Meta\DataType')->getDataTypes();
        $storageType = $dataTypes[$this->definition['data_type']]['type'];
        safe_delete('txp_meta_value_'.$storageType, 'meta_id = '.$this_id);
        safe_delete('txp_meta_options', 'meta_id = '.$this_id);
        safe_delete('txp_lang', $langClause);
        safe_delete('txp_meta', 'id = '.$this_id);
        safe_delete('txp_meta_fieldsets', 'meta_id = '.$this_id);
        safe_delete('txp_meta_delta', 'ABS(meta_id) = '.$this_id);

        return true;
    }

    /**
     * Stash value(s) against this meta field.
     */

    public function store()
    {

    }

    /**
     * Set parts of the field meta definition, ready for saving. Chainable.
     *
     * @param array $data Name-value tuples that define or replace existing properties
     * @see save()
     */

    public function set($data = array())
    {
        foreach ($data as $key => $item) {
            if (in_array($key, $this->properties)) {
                $this->definition[$key] = $item;
            }
        }

        return $this;
    }

    /**
     * Set the value(s) for this field, ready for storing. Chainable.
     *
     * @see store()
     */

    public function setValue($data = array())
    {
        foreach ($data as $key => $item) {

        }

        return $this;
    }

    /**
     * Get the contents of the given field(s), or all fields if empty.
     *
     * @param  string|array $field Field name(s): single item, array, or comma-separated list
     * @return array               The requested item(s) with their key as index
     */

    public function get($field = array())
    {
        if (!is_array($field)) {
            $field = do_list($field);
        }

        if (!$field) {
            $field = $this->properties;
        }

        $out = array();

        foreach ($field as $item) {
            switch ($item) {
                case 'options':
                    $out[$item] = $this->options;
                    break;
                case 'default':
                    $out[$item] = $this->default;
                    break;
                case 'content':
                    $out[$item] = $this->content;
                    break;
                case 'option_query':
                    $out[$item] = $this->optionQuery;
                    break;
                case 'title':
                    $out[$item] = isset($this->definition['title'][$this->lang])
                        ? $this->definition['title'][$this->lang]
                        : '';
                    break;
                default:
                    if (in_array($item, $this->properties)) {
                        $out[$item] = isset($this->definition[$item]) ? $this->definition[$item] : null;
                    }
                    break;
            }
        }

        return (count($out) === 1) ? reset($out) : $out;
    }

    /**
     * Return the correct in-use 'value' column name for this field.
     *
     * @return string Either 'value' or 'value_raw'
     */

    public function getValueField()
    {
        return ($this->hasTextfilter() ? 'value_raw' : 'value');
    }

    /**
     * Get the content in this field.
     */

    public function getContent()
    {
        return $this->content;
    }

    /**
     * Fetch the label prefix value.
     */

    public function getLabelPrefix()
    {
        return $this->labelPfx;
    }

    /**
     * Fetch the help prefix value.
     *
     * @param  string $type Flavour of pophelp to build (pophelp or inline)
     */

    public function getHelpPrefix($type = 'pophelp')
    {
        return ($type === 'pophelp') ? $this->helpPfx : $this->inlineHelpPfx;
    }

    /**
     * Fetch the option prefix value.
     */

    public function getOptionPrefix()
    {
        return $this->optionPfx;
    }

    /**
     * Fetch a label reference from the field and value identifiers.
     *
     * @param  int    $meta_id  Field identifier
     * @param  int    $value_id Value identifier
     * @return string       Label reference (txp_lang named key)
     */

    public function getLabelReference($meta_id, $value_id)
    {
        return $this->getLabelPrefix() . intval($meta_id) . '_' . intval($value_id);
    }

    /**
     * Fetch a help reference from the field and value identifiers.
     *
     * @param  int    $meta_id  Field identifier
     * @param  int    $value_id Value identifier
     * @param  string $type Flavour of pophelp to build (pophelp or inline)
     * @return string       Help reference (txp_lang named key)
     */

    public function getHelpReference($meta_id, $value_id, $type = 'pophelp')
    {
        return $this->getHelpPrefix($type) . intval($meta_id) . '_' . intval($value_id);
    }

    /**
     * Fetch an option reference from the field and value identifiers.
     *
     * @param  int    $meta_id  Field identifier
     * @param  int    $value_id Option value identifier
     * @return string       Option reference (txp_lang named key)
     */

    public function getOptionReference($meta_id, $value_id)
    {
        return $this->getOptionPrefix() . intval($meta_id) . '_' . intval($value_id);
    }

    /**
     * Dumb down the name for URL and string reference purposes.
     *
     * @param  string $name Key name upon which to operate
     * @return string
     */

    protected function sanitizeName($name)
    {
        return str_replace('-', '_', strtolower(sanitizeForUrl($name)));
    }

    /**
     * Determine whether this field uses a textfilter.
     *
     * @return bool
     */

    public function hasTextfilter()
    {
        if (!in_array($this->get('data_type'), array('varchar', 'text'), true)
            || !isset($this->definition['textfilter'])
            || $this->definition['textfilter'] === ''
        ) {
            return false;
        }

        return empty($this->dataType['textfilter']) ? false : true;
    }

    /**
     * Render a custom field to the screen using an appropriate widget.
     *
     * The rendered widget can be customised via the 'meta_ui > render'
     * callback event.
     *
     * @param  int          $num     Custom field number
     * @param  string       $type    Data type key
     * @param  string|array $content Content | array of selected content options
     * @param  string       $label   Label identifier
     * @param  string|array $help    Help text item | array(help text item, inline help text)
     * @param  array        $atts    Attribute pairs to assign to wrapper
     * @param  array        $wraptag Tag(s) to wrap the value / label in, or empty to omit
     * @return HTML
     */

    public function render($preview = false, $atts = array(), $labelAtts = array(), $queryContext = array())
    {
        $widget = '';
        $num = $this->get('id');

        $name = 'custom_' . $num;
        $label = $this->get('name');
        $labelAtts += array('id' => 'custom-container-' . $num);
        $id = 'custom-' . $num;
        $class = 'custom-field ' . $id;
        $fieldCol = $this->getValueField();
        $labelRef = $this->getLabelReference($num, 0);
        $help = $this->getHelpReference($num, 0);
        $inlineHelp = $this->getHelpReference($num, 0, 'inline');
        $type = $this->get('render');
        $isVirtual = $this->get('data_type') === 'virtual' || $type === 'virtual';
        $type = $isVirtual ? 'textArea' : $type;
        $options = array();
        $thisContent = array();

        foreach ($this->content as $idx => $row) {
            if (isset($row[$fieldCol])) {
                $thisContent[] = $row[$fieldCol];
            } else {
                $thisContent[] = is_array($row) ? $row[$fieldCol] : $row;
            }
        }

        if (!empty($this->dataType['options']) && $this->dataType['options'] === true) {
            $options = $this->loadOptions(false, $queryContext)->get('options');
        }

        switch ($type) {
            case 'textInput':
                $widget = \Txp::get('\Textpattern\UI\Input', $name, 'text', implode('', $thisContent))
                    ->setAtts($atts + array(
                        'size' => INPUT_REGULAR,
                        'id'   => $id,
                    ));
                break;
            case 'yesNoRadio':
                $widget = \Txp::get('\Textpattern\UI\YesNoRadioSet', $name, implode('', $thisContent));
                break;
            case 'onOffRadio':
                $widget = \Txp::get('\Textpattern\UI\OnOffRadioSet', $name, implode('', $thisContent));
                break;
            case 'radioSet':
                $vals = array();

                foreach ($options as $idx => $opt) {
                    $vals[$opt['name']] = isset($opt['label'])
                        ? $opt['label']
                        : gTxt($this->getOptionReference($num, $opt['value_id']));
                }

                $widget = \Txp::get('\Textpattern\UI\RadioSet', $name, $vals, implode('', $thisContent));
                break;
            case 'checkbox':
                $widget = \Txp::get('\Textpattern\UI\Checkbox', $name, implode('', $thisContent), (bool)$thisContent)
                    ->setAtts($atts + array(
                        'id'   => $id,
                    ));
                break;
            case 'checkboxSet':
                $vals = array();

                foreach ($options as $idx => $opt) {
                    $vals[$opt['name']] = isset($opt['label'])
                        ? $opt['label']
                        : gTxt($this->getOptionReference($num, $opt['value_id']));
                }

                // @todo Beef up tags with some form of wraptag? ul/li would be handy here.
                $widget = \Txp::get('\Textpattern\UI\CheckboxSet', $name, $vals, $thisContent);
                break;
            case 'selectInput':
            case 'multiSelect':
                $vals = array();

                foreach ($options as $idx => $opt) {
                    $vals[$opt['name']] = isset($opt['label'])
                        ? $opt['label']
                        : gTxt($this->getOptionReference($num, $opt['value_id']));
                }

                $widget = \Txp::get('\Textpattern\UI\Select', $name, $vals, $thisContent)
                    ->setAtts($atts + array(
                        'id'   => $id,
                    ));

                if ($type === 'multiSelect') {
                    $widget->setMultiple();
                }

                break;
            case 'textArea':
                $widget = \Txp::get('\Textpattern\UI\Textarea', $name, implode('', $thisContent))
                    ->setAtts($atts + array(
                        'id'   => $id,
                        'readonly' => $isVirtual,
                    ));
                break;
            case 'date':
            case 'time':
            case 'dateTime':
            case 'number':
            case 'range':
                $type = ($type === 'dateTime') ? 'datetime-local' : $type;
                $widget = \Txp::get('\Textpattern\UI\Input', $name, strtolower($type), implode('', $thisContent))
                    ->setAtts($atts + array(
                        'id'   => $id,
                    ));
                break;
            default:
                $widget = callback_event('meta_ui', 'render', 0, compact('num', 'id', 'name', 'type', 'labelRef', 'options', 'help', 'thisContent'), $queryContext);
                break;
        }

        $textarea_options = $preview ? n . tag(gTxt('view_preview_short'), 'button', array(
            'class'             => 'txp-preview txp-reduced-ui-button',
            'data-preview-link' => $name,
            'type'              => 'button',
        )) : '';

        return inputLabel($id, $widget, array(txpspecialchars($labelRef), $textarea_options), array($help, $inlineHelp), $labelAtts);
    }
}
