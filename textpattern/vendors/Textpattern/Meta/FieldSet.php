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
 * A collection of custom fields.
 *
 * Whereas a field's name can be reused between content types, each field
 * has a custom_N id, which is unique across ALL types.
 *
 * @since   5.0.0
 * @package CustomField
 */

namespace Textpattern\Meta;

class FieldSet implements \IteratorAggregate
{
    /**
     * Collection of Meta_Field entities by content type.
     *
     * @var array
     */

    protected static $collection = array();
    protected static $fields = null;

    /**
     * Filtered collection of Meta_Field entities by content type.
     *
     * @var array
     */

    protected $filterCollection = array();
    protected $typeKeys = array();

    protected $type = null;
    protected $content = null;
    protected $table = null;

    /**
     * Constructor for the field set.
     *
     * @param null|string|int|array $type Content type to load
     */

    public function __construct($type = null, $content_id = null)
    {
        if (!isset(static::$fields)) {
            static::$fields = safe_column('id', 'txp_meta');
        }

        if (isset($content_id)) {
            list($content_id, $table) = (array)$content_id + array(1 => null);
        }

        $this->type = null;
        $this->content = $content_id = isset($content_id) ? intval($content_id) : null;
        $this->table = $table = isset($table) ? intval($table) : null;

        if ($type === null) {
            $types = static::$fields;
        } elseif (is_string($type)) {
            $types = implode(',', \Txp::get('\Textpattern\Meta\ContentType')->getEntities($type));
            $types = $types ? safe_column_num('meta_id', 'txp_meta_fieldsets', "type_id IN ($types)") : array();
        } elseif (is_int($type)) {
            $this->type = $type = \Txp::get('\Textpattern\Meta\ContentType')->getEntity($type);
            $types = $type ? safe_column(array('meta_id', 'optional'), 'txp_meta_fieldsets', "type_id = $type") : array();
        } elseif (is_array($type)) {
            $types = array_map('intval', $type);
        } else {
            $types = array();
        }
        
        if (!is_int($type)) {
            $type = null;
            $types = array_fill_keys($types, 0);
        }

        $this->typeKeys = $types = array_intersect_key($types, static::$fields);

        if ($type && $content_id) {
            $types = array_filter($types, function ($optional) {
                return !$optional;
            });

            foreach (safe_column('meta_id', 'txp_meta_delta', "content_id = $content_id AND type_id = $type") as $meta_id) {
                if ($meta_id < 0) {
                    unset($types[-$meta_id]);
                } elseif ($meta_id > 0 && isset($this->typeKeys[$meta_id])) {
                    $types[$meta_id] = 1;
                }
            }
        }

        if ($to_fetch = implode(',', array_keys(array_diff_key($types, self::$collection)))) {
            if ($cfs = getRows("SELECT * FROM ".PFX."txp_meta WHERE id IN ($to_fetch) ORDER BY family")
            ) {
                foreach ($cfs as $def) {
                    self::$collection[$def['id']] = new Field($def);
                }
            }
        }

        $this->filterCollection = array_intersect_key(self::$collection, $types);
    }

    /**
     * Set the given collection indexed by the given property. Chainable.
     *
     * @param  string $type Content type
     * @param  string $by   The key by which to index the collection (id, name, field)
     * @return array
     */

    public function filterCollection($by = null)
    {
        if (in_array($by, array('id', 'name', 'field'))) {
            $collection = $this->filterCollection;    
            $this->filterCollection = array();

            switch ($by) {
                case 'id':
                    foreach ($collection as $idx => $def) {
                        $this->filterCollection[$def->get('id')] = $def;
                    }

                    break;
                case 'name':
                    foreach ($collection as $idx => $def) {
                        $this->filterCollection[$def->get('name')] = $def;
                    }

                    break;
                case 'field':
                    foreach ($collection as $idx => $def) {
                        $this->filterCollection['custom_' . $def->get('id')] = $def;
                    }

                    break;
            }
        }

        return $this;
    }

    /**
     * Filter the given collection items that are still "in date" at a specified timestamp. Chainable.
     *
     * @param  string $type Content type
     * @param  int    $when UNIX timestamp cutoff point at which the field becomes invalid
     * @return array
     */

    public function filterCollectionAt($when = null)
    {
        global $txpnow;

        if ($when === null) {
            $when = $txpnow;
        }

        assert_int($when);

        if (isset($this->filterCollection)) {
            foreach ($this->filterCollection as $idx => $def) {
                $created = $def->get('created');
                $expires = $def->get('expires');

                if (isset($created) && $when < safe_strtotime($created) || isset($expires) && $when > safe_strtotime($expires)) {
                    unset($this->filterCollection[$idx]);
                }
            }
        }

        return $this;
    }

    /**
     * Stash the value of each field in the collection. Chainable.
     */

    public function store($varray, $contentType = null, $contentId = null, $all = false)
    {
        isset($contentType) or $contentType = $this->type;
        isset($contentId) or $contentId = $this->content;
        $contentType = \Txp::get('\Textpattern\Meta\ContentType')->getEntity($contentType);
        $cfq = array();
        $out = array();
        $table_id = $this->table;

        if ($showonly = (empty($contentId) || empty($contentType))) {
//            $type = !empty($varray['type']) ? (int)$varray['type'] : 0;
//            $table_id = $type ? \Txp::get('\Textpattern\Meta\ContentType')->getEntityTable($type) : 0;

            if ($table_id and $tableData = \Txp::get('\Textpattern\Meta\ContentType')->getTableColumnMap($table_id)) {
                $table = $tableData['table'];
                $column = $tableData['column'];
                $idx = str_replace($table.'.', '', $column);
                $content_id = isset($varray[$idx]) ? doSlash($varray[$idx]) : false;
            }
        }

        $dataTypes = \Txp::get('\Textpattern\Meta\DataType')->getDataTypes();

        foreach ($this->filterCollection as $id => $def) {
            $cf_type_key = $def->get('data_type');
            $cf_type = $dataTypes[$cf_type_key]['type'];
            $cf_name = $def->get('name');
            $cf_delimiter = $def->get('delimiter');
            $custom_x = "custom_{$id}";
            $raw = $out[$cf_name] = array();
            isset($cfq[$cf_type][$id]) or $cfq[$cf_type][$id] = array();

            if (isset($varray[$custom_x])) {
                if (is_array($varray[$custom_x])) {
                    foreach($varray[$custom_x] as $cf_value) {
                        $raw[] = $cf_value;
                    }
                } else {
                    $raw[] = $varray[$custom_x];
                }
            } else {
                $raw[] = false;
            }

            $filter = $def->hasTextfilter() ? $def->get('textfilter') : null;

            foreach ($raw as $rawVal) {
                $cooked = $filter === null ? $rawVal : \Txp::get('Textpattern\Textfilter\Registry')->filter(
                    $filter,
                    $rawVal,
                    array('field' => $custom_x, 'options' => array('lite' => false), 'data' => array())
                );

                $out[$cf_name][] = $cooked;

                if ($rawVal !== false) {
                    $cfq[$cf_type][$id][] = "value = '" . doSlash($cooked) . "'" .
                        ($filter === null ? "" : ", value_raw = '" . doSlash($rawVal) . "'");
                }
            }

            $out[$cf_name] = implode((string)$cf_delimiter, $out[$cf_name]);

            if ($cf_type_key === 'virtual' || $def->get('render') === 'virtual') {
                unset($cfq[$cf_type][$id]);
                if (empty($cfq[$cf_type])) {
                    unset($cfq[$cf_type]);
                }

                if ($showonly && !empty($content_id)) {
                    $query = implode('', $def->loadContent()->getContent());
                    $query = preg_replace('/\{\s*(\w+)\s*\}/' , PFX.'\1 AS _\1', $query);
                    $out[$cf_name] = $query ? getThing('SELECT ('.$query.') FROM '.safe_pfx_j($table)." WHERE $column = '$content_id'") : $query;
                }
            }
        }

        if ($showonly) {
            return $out;
        }

        assert_int($contentId);
//        $table_id = \Txp::get('\Textpattern\Meta\ContentType')->getEntityTable($contentType);
        safe_upsert('txp_meta_registry', array('table_id' => $table_id, 'content_id' => $contentId, 'type_id' => $contentType));

        // Store the values in the appropriate custom field table based on its data type.
        if ($table_id) {
            foreach ($cfq as $tableType => $data) {
                $tableName = 'txp_meta_value_'.$tableType;
                $metaIds = implode(',', array_keys($data));
                safe_delete($tableName, "table_id = $table_id AND content_id = $contentId AND meta_id IN ($metaIds)");

                foreach ($data as $metaId => $content) {
                    if ($all || isset($this->filterCollection[$metaId])) {
                        foreach ($content as $valueId => $set) {
                            $set .= ", value_id = $valueId, table_id = $table_id, content_id = $contentId, meta_id = $metaId";
                            safe_insert($tableName, $set);
                        }
                    }
                }
            }
        }

        return $this;
    }

    /**
     * Updates fields in the collection. Chainable.
     */

    public function update($metaId = null, $newType = null, $opts = null)
    {
        if ($metaId !== null) {
            if ($opts !== true || !is_array($metaId)) {
                $metaId = is_int($metaId) ? array($metaId) : array_map('intval', do_list_unique($metaId));
                $metaId = array_fill_keys(array_filter($metaId), 0);
            }

            $metaId = $metaId ? array_intersect_key($metaId, static::$fields) : array();

            if (isset($opts) && $opts !== true) {
                $opts_array = is_array($opts);
                foreach ($metaId as $id => $val) {
                    $metaId[$id] = intval($opts_array ? in_array($id, $opts) : !!$opts);
                }
            }
        }

        if ($newType === false) {
            $this->delete($metaId);
        } elseif ($newType === true) {
            $this->insert($metaId);
        } else {
            $newType = isset($newType) ? \Txp::get('\Textpattern\Meta\ContentType')->getEntity((int)$newType) : $this->type;

            if ($newType != $this->type) {
                // Change type.
                $this->export($newType);
            }

            $old_meta = array_intersect_key($this->typeKeys, $this->filterCollection);

            if ($meta_in = $metaId ? array_diff_assoc($metaId, $old_meta) : array()) {
                $this->insert($meta_in);
            }

            if ($meta_out = $metaId ? array_diff_key($old_meta, $metaId) : $old_meta) {
                $this->delete($meta_out);
            }
        }

        return $this;
    }

    /**
     * Insert fields in the collection. Chainable.
     */

    private function insert($metaId = null)
    {
        if ($metaId && $contentType = (int)$this->type) {//single entity only
            $contentId = $this->content;
            $values = array();

            foreach ($metaId as $meta_id => $optional) {
                if ($contentId === null) {
                    $values[$meta_id] = "($contentType, $meta_id, $optional)";
                } else {
                    $values[$meta_id] = "($contentId, $contentType, $meta_id)";
                }
            }
            // Insert the values of the appropriate custom field table based on its data type.
            if ($contentId === null) {// Insert the fieldset for the content type.
                $meta_out = array_filter($metaId);
                $meta_in = array_diff_key($metaId, $meta_out);
                $this->typeKeys = $metaId + $this->typeKeys;
                safe_query('INSERT INTO ' . safe_pfx('txp_meta_fieldsets') .
                    " (type_id, meta_id, optional) VALUES " . implode(',', $values) .
                    ' ON DUPLICATE KEY UPDATE optional = VALUES(optional)');

                if ($meta_in) {
                    safe_delete('txp_meta_delta', "type_id = {$contentType} AND meta_id IN (".implode(',', array_keys($meta_in)).")");
                }
            } elseif ($contentId) {// Insert the fieldset for the content item.
                $opts = array_filter($this->typeKeys);
                $coms = array_diff_key($this->typeKeys, $opts);
                safe_delete('txp_meta_delta', "content_id = {$contentId} AND type_id = {$contentType} AND -meta_id IN (".implode(',', array_keys($metaId)).")");

                if ($values = array_diff_key($values, $coms)) {
                    safe_query('INSERT IGNORE INTO ' . safe_pfx('txp_meta_delta') . ' (content_id, type_id, meta_id) VALUES ' . implode(',', $values));
                }
            }

            if ($metaId = array_diff_key($metaId, $this->filterCollection)) {
                $this->filterCollection += \Txp::get('\Textpattern\Meta\FieldSet', array_keys($metaId))->getItem();
            }
        }

        return $this;
    }

    /**
     * Delete fields from the collection. Chainable.
     */

    private function delete($metaId = null)
    {
        if ($contentType = $this->type) {
            $table_id = $this->table;// ?: \Txp::get('\Textpattern\Meta\ContentType')->getEntityTable($contentType);
            $metaQuery = $metaId ? " AND meta_id IN (".implode(',', array_keys($metaId)).")" : '';
            
            if ($contentId = $this->content) {
                $deleteQuery = $contentQuery = " AND content_id = $contentId";
            } else {
                $contentQuery = '';
                $ids = safe_column_num('content_id', 'txp_meta_registry', "type_id = {$contentType}");
                $deleteQuery = $ids ? ' AND content_id IN ('.implode(',', $ids).')' : '';
            }

            if ($deleteQuery && $table_id) {
                // Delete the values of the appropriate custom field table based on its data type.
                $deleted = array();
                $dataTypes = \Txp::get('\Textpattern\Meta\DataType')->getDataTypes();

                foreach ($this->filterCollection as $def) {
                    $dataType = $def->get('data_type');
                    $tableName = 'txp_meta_value_'.$dataTypes[$dataType]['type'];

                    if (isset($deleted[$tableName])) {
                        continue;
                    }

                    safe_delete($tableName, "table_id = {$table_id}{$deleteQuery}{$metaQuery}");
                    $deleted[$tableName] = true;
                }
            }

            if ($contentId === null) {
                safe_delete('txp_meta_fieldsets', "type_id = {$contentType}{$metaQuery}");
                $metaQuery = str_replace('meta_id', 'ABS(meta_id)', $metaQuery);
                $this->typeKeys = $metaId === null ? array() : array_diff_key($this->typeKeys, $metaId);
            }

            safe_delete('txp_meta_delta', "type_id = {$contentType}{$contentQuery}{$metaQuery}");
            $this->filterCollection = $metaId === null ? array() : array_diff_key($this->filterCollection, $metaId);

            if (empty($metaQuery)) {
                safe_delete('txp_meta_registry', "type_id = {$contentType}{$contentQuery}");
            } elseif ($contentId && $metaId = array_intersect_key(array_filter($metaId, function($v) { return !$v; }), $this->typeKeys)) {
                $values = array();

                foreach (array_keys($metaId) as $meta_id) {
                    $values[] = "($contentId, $contentType, -$meta_id)";
                }

                safe_query('INSERT IGNORE INTO ' . safe_pfx('txp_meta_delta') . ' (content_id, type_id, meta_id) VALUES ' . implode(',', $values));
            }
        }

        return $this;
    }


    /**
     * Replace the type of the collection. Chainable.
     */

    private function export($newType)
    {
        $contentId = $this->content;
        $table_id = $this->table;

        if (empty($newType)) {
            $this->delete();
        } elseif ($contentType = $this->type) {
            $contentQuery = isset($contentId) ? " AND content_id = $contentId" : '';

            if ($contentId === null) {
                safe_update('txp_meta_fieldsets', "type_id = {$newType}", "type_id = {$contentType}");
            }

            safe_update('txp_meta_registry', "type_id = {$newType}", "type_id = {$contentType}{$contentQuery}");
            safe_delete('txp_meta_delta', "type_id = {$contentType}{$contentQuery}");
        } elseif ($contentId && $table_id) {
            //$table_id = \Txp::get('\Textpattern\Meta\ContentType')->getEntityTable($newType);
            safe_insert('txp_meta_registry', "table_id = $table_id, content_id = {$contentId}, type_id = {$newType}");
        }

        $this->type = $newType;
        $newthis = \Txp::get('\Textpattern\Meta\FieldSet', $newType, $contentId);
        $this->filterCollection = $newthis->getItem();
        $this->typeKeys = $newthis->getKeys();

        return $this;
    }

    /**
     * Render the collection select widget.
     *
     * @todo
     */

    public function render()
    {
        $selected = array_keys(array_intersect_key($this->typeKeys, $this->filterCollection));
        $fields = array();

        foreach (array_intersect_key(self::$collection, $this->typeKeys) as $key => $value) {
            $fields[$key] = $value->get('name');
        }
//        $fields = safe_column(array('id', 'name'), 'txp_meta', "id IN (" . implode(',', array_keys($this->typeKeys)) . ") ORDER BY name");

        return inputLabel(
            'meta',
            ($fields ? selectInput(
                    array('name' => 'meta'),
                    $fields, $selected, false, '', 'meta-select') : gTxt('none')).sLink('meta', '', gTxt('edit')),
            'custom',
            array('meta', 'instructions_meta'),
            array('class' => 'txp-form-field meta')
        );
    }

    /**
     * Reorder the collection by the given attribute. Chainable.
     *
     * @todo
     */

    public function orderBy($property = null)
    {
        return $this;
    }

    /**
     * Reset any filters back to the full collection. Chainable.
     */

    public function reset()
    {
        $this->filterCollection = array_intersect_key(self::$collection, $this->typeKeys);

        return $this;
    }

    /**
     * Fetch the given item from the collection.
     *
     * @param  string $item The key of the item to retrieve
     */

    public function getItem($item = null)
    {
        if (!isset($item)) {
            return $this->filterCollection;
        } elseif (isset($this->filterCollection[$item])) {
            return $this->filterCollection[$item];
        }

        return array();
    }

    /**
     * Fetch the keys from the collection.
     * @return array
     */

    public function getKeys()
    {
        return $this->typeKeys;
    }


    /**
     * Fetch the type from the collection.
     * @return array
     */

    public function getType()
    {
        return $this->type;
    }

    /**
     * IteratorAggregate interface.
     *
     * @return ArrayIterator
     * @see    IteratorAggregate
     */

    #[\ReturnTypeWillChange]
    public function getIterator()
    {
        return new \ArrayIterator($this->filterCollection);
    }
}
