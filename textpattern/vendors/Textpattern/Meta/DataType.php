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
 * A collection of data type mappings for custom fields.
 *
 * Each entry is a set of properties that define the way
 * the data type is represented in Textpattern.
 *
 * @since   5.0.0
 * @package CustomField
 */

namespace Textpattern\Meta;

class DataType implements \IteratorAggregate, \Textpattern\Container\ReusableInterface
{
    /**
     * Data type identifiers and their SQL storage types and column sizes.
     * The tinyint and virtual data types are backed by tinyint and varchar storage.
     *
     * @var array
     */
    protected $dataTypeMap = array(
        'date'     => array('type' => 'date', 'size' => null),
        'datetime' => array('type' => 'datetime', 'size' => null),
        'float'    => array('type' => 'float', 'size' => null),
        'int'      => array('type' => 'int', 'size' => 12),
        'text'     => array('type' => 'text', 'size' => null),
        'time'     => array('type' => 'time', 'size' => null),
        'tinyint'  => array('type' => 'tinyint', 'size' => null),
        'varchar'  => array('type' => 'varchar', 'size' => 7500),
        'virtual'  => array('type' => 'varchar', 'size' => 7500),
    );

    /**
     * Input controls used for Default and option values.
     *
     * @var array
     */
    protected $inputTypeMap = array(
        'date'     => array('type' => 'date'),
        'datetime' => array('type' => 'datetime-local'),
        'float'    => array('type' => 'number', 'step' => 'any'),
        'int'      => array('type' => 'number', 'step' => '1'),
        'text'     => array('type' => 'textarea'),
        'time'     => array('type' => 'time'),
        'tinyint'  => array('type' => 'number', 'step' => '1'),
        'virtual'  => array('type' => 'textarea'),
    );

    /**
     * Renderer behavior, independent from storage type.
     *
     * @var array
     */
    protected $rendererMap = array(
        'checkbox' => array(
            'textfilter'  => false,
            'options'     => false,
            'delimited'   => false,
            'constraints' => array('MinSelected'),
        ),
        'checkboxSet' => array(
            'textfilter'  => false,
            'options'     => true,
            'delimited'   => true,
            'constraints' => array('MinSelected', 'MaxSelected'),
        ),
        'date' => array(
            'textfilter'  => false,
            'options'     => false,
            'delimited'   => false,
            'constraints' => array('Min', 'Max'),
        ),
        'dateTime' => array(
            'textfilter'  => false,
            'options'     => false,
            'delimited'   => false,
            'constraints' => array('Min', 'Max'),
        ),
        'multiSelect' => array(
            'textfilter'  => true,
            'options'     => true,
            'delimited'   => true,
            'constraints' => array('MinSelected', 'MaxSelected'),
        ),
        'number' => array(
            'textfilter'  => false,
            'options'     => false,
            'delimited'   => false,
            'constraints' => array('Min', 'Max', 'Step'),
        ),
        'onOffRadio' => array(
            'textfilter'  => false,
            'options'     => false,
            'delimited'   => false,
            'constraints' => false,
        ),
        'radioSet' => array(
            'textfilter'  => false,
            'options'     => true,
            'delimited'   => false,
            'constraints' => false,
        ),
        'range' => array(
            'textfilter'  => false,
            'options'     => false,
            'delimited'   => false,
            'constraints' => array('Min', 'Max', 'Step'),
        ),
        'selectInput' => array(
            'textfilter'  => true,
            'options'     => true,
            'delimited'   => false,
            'constraints' => array('MinSelected'),
        ),
        'textArea' => array(
            'textfilter'  => true,
            'options'     => false,
            'delimited'   => false,
            'constraints' => array('MinLength', 'MaxLength'),
        ),
        'textInput' => array(
            'textfilter'  => true,
            'options'     => false,
            'delimited'   => false,
            'constraints' => array('MinLength', 'MaxLength'),
        ),
        'time' => array(
            'textfilter'  => false,
            'options'     => false,
            'delimited'   => false,
            'constraints' => array('Min', 'Max'),
        ),
        'yesNoRadio' => array(
            'textfilter'  => false,
            'options'     => false,
            'delimited'   => false,
            'constraints' => false,
        ),
    );

    /**
     * Default data type used when a new field is created with a renderer.
     *
     * @var array
     */
    protected $defaultTypeMap = array(
        'checkbox' => 'tinyint',
        'checkboxSet' => 'varchar',
        'date' => 'date',
        'dateTime' => 'datetime',
        'multiSelect' => 'varchar',
        'number' => 'int',
        'onOffRadio' => 'tinyint',
        'radioSet' => 'tinyint',
        'range' => 'int',
        'selectInput' => 'varchar',
        'textArea' => 'text',
        'textInput' => 'varchar',
        'time' => 'time',
        'yesNoRadio' => 'tinyint',
    );

    /**
     * Renderers available for each data type in the field editor.
     *
     * @var array
     */
    protected $renderersByDataType = array(
        'date' => array('date', 'selectInput', 'multiSelect', 'checkboxSet', 'radioSet'),
        'datetime' => array('dateTime', 'selectInput', 'multiSelect', 'checkboxSet', 'radioSet'),
        'float' => array('number', 'range', 'selectInput', 'multiSelect', 'checkboxSet', 'radioSet'),
        'int' => array('number', 'range', 'selectInput', 'multiSelect', 'checkboxSet', 'radioSet'),
        'text' => array('textArea'),
        'time' => array('time', 'selectInput', 'multiSelect', 'checkboxSet', 'radioSet'),
        'tinyint' => array('yesNoRadio', 'checkbox', 'onOffRadio', 'checkboxSet', 'radioSet'),
        'varchar' => array('textInput', 'selectInput', 'multiSelect', 'checkboxSet', 'radioSet'),
        'virtual' => array('textArea'),
    );

    /**
     * Renderer names grouped by renderer attributes.
     *
     * @var array
     */

    protected $typesBy = array(
        'delimited' => array(),
        'options' => array(),
        'query' => array(),
        'textfilter' => array(),
    );

    /**
     * Allow plugins to extend the separate catalogs via the
     * 'txp.meta > data.types' callback.
     */

    public function __construct()
    {
        $catalog = array(
            'data_types' => $this->dataTypeMap,
            'input_types' => $this->inputTypeMap,
            'renderers' => $this->rendererMap,
            'default_types' => $this->defaultTypeMap,
            'renderers_by_data_type' => $this->renderersByDataType,
        );

        callback_event_ref('txp.meta', 'data.types', 0, $catalog);

        $this->dataTypeMap = isset($catalog['data_types']) ? $catalog['data_types'] : array();
        $this->inputTypeMap = isset($catalog['input_types']) ? $catalog['input_types'] : array();
        $this->rendererMap = isset($catalog['renderers']) ? $catalog['renderers'] : array();
        $this->defaultTypeMap = isset($catalog['default_types']) ? $catalog['default_types'] : array();
        $this->renderersByDataType = isset($catalog['renderers_by_data_type']) ? $catalog['renderers_by_data_type'] : array();
    }

    /**
     * Return storage types and their column sizes.
     *
     * @param  string|array $exclude List of storage types to exclude
     * @return array        A storage type map array
     */

    public function getDataTypes($exclude = array())
    {
        $map = $this->dataTypeMap;

        if (!is_array($exclude)) {
            $exclude = do_list($exclude);
        }

        foreach ($exclude as $remove) {
            unset($map[(string)$remove]);
        }

        return $map;
    }

    /**
     * Return input control definitions by data type.
     *
     * @return array
     */

    public function getInputTypes()
    {
        return $this->inputTypeMap;
    }

    /**
     * Return renderer definitions and their behavior.
     *
     * @param  string|array $exclude List of renderer keys to exclude
     * @return array        A renderer map
     */

    public function getRenderers($exclude = array())
    {
        $map = $this->rendererMap;

        if (!is_array($exclude)) {
            $exclude = do_list($exclude);
        }

        foreach ($exclude as $remove) {
            unset($map[(string)$remove]);
        }

        return $map;
    }

    /**
     * Return the default storage type for a renderer.
     *
     * @param  string $renderer Renderer key
     * @return string|null
     */

    public function getDefaultType($renderer)
    {
        return isset($this->defaultTypeMap[$renderer]) ? $this->defaultTypeMap[$renderer] : null;
    }

    /**
     * Return renderers available for each data type in the field editor.
     *
     * @return array
     */

    public function getRenderersByDataType()
    {
        return $this->renderersByDataType;
    }

    /**
     * Return renderer names that match the given attribute.
     *
     * @param  string       $column  Renderer attribute to fetch
     * @param  string|array $exclude List of renderer names to exclude
     * @return array        Renderer names with the given attribute set true
     */

    public function getBy($column, $exclude = array())
    {
        $out = array();

        if (array_key_exists($column, $this->typesBy)) {
            if (empty($this->typesBy[$column])) {
                $map = $this->rendererMap;

                foreach ($map as $key => $data_type) {
                    if (isset($data_type[$column]) && !empty($data_type[$column])) {
                        $this->typesBy[$column][] = $key;
                    }
                }
            }

            $out = $this->typesBy[$column];
            $exclude = do_list($exclude);

            foreach ($exclude as $remove) {
                unset($out[(string)$remove]);
            }
        }

        return $out;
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
        return new \ArrayIterator($this->getRenderers());
    }
}
