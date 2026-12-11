<?php

/*
 * Textpattern Content Management System
 * http://textpattern.com
 *
 * Copyright (C) 2015 The Textpattern Development Team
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

use Textpattern\Meta\Field;
use Textpattern\Meta\FieldSet;
use Textpattern\Meta\DataType;
use Textpattern\Meta\ContentType;
use Textpattern\Validator\Validator;
use Textpattern\Search\Filter;

if (!defined('TXPINTERFACE')) {
    die('TXPINTERFACE is undefined.');
}

if ($event == 'meta') {
    require_privs('meta');

    global $vars;

    $vars = array(
        'id',
        'name',
        'labelStr',
        'content_type',
        'data_type',
        'render',
        'family',
        'textfilter',
        'delimiter',
        'option_query',
        'created',
        'reset_time',
        'modified',
        'expires',
        'expire_now',
    );

    global $all_content_types, $all_data_types, $all_render_types;
    $all_content_types = Txp::get('\Textpattern\Meta\ContentType')->getItem('label', array(), 'id');
    $dataTypeObj = Txp::get('\Textpattern\Meta\DataType');
    $dataMap = $dataTypeObj->getRenderers();
    $all_render_types = array_combine(array_keys($dataMap), array_keys($dataMap));
    $dataMap = $dataTypeObj->getDataTypes();
    $all_data_types = array_combine(array_keys($dataMap), array_keys($dataMap));

    $available_steps = array(
        'meta_list'          => false,
        'meta_edit'          => false,
        'meta_save_ui'       => true,
        'meta_change_pageby' => true,
        'meta_multi_edit'    => true,
    );

    if ($step && bouncer($step, $available_steps)) {
        $step();
    } else {
        meta_list();
    }
}

/**
 * The main panel listing all meta data (custom fields).
 *
 * @param string|array $message The activity message
 */

function meta_list($message = '')
{
    global $app_mode, $event, $step, $all_content_types, $meta_list_pageby, $txp_user;

    pagetop(gTxt('tab_meta'), $message);

    extract(gpsa(array(
        'page',
        'sort',
        'dir',
        'crit',
        'search_method',
    )));

    if ($sort === '') {
        $sort = get_pref('meta_sort_column', 'name');
    } else {
        if (!in_array($sort, array('id', 'name', 'render', 'family', 'created', 'modified', 'expires'))) {
            $sort = 'name';
        }

        set_pref('meta_sort_column', $sort, 'meta', PREF_HIDDEN, '', 0, PREF_PRIVATE);
    }

    if ($dir === '') {
        $dir = get_pref('meta_sort_dir', 'asc');
    } else {
        $dir = ($dir == 'asc') ? "asc" : "desc";
        set_pref('meta_sort_dir', $dir, 'meta', PREF_HIDDEN, '', 0, PREF_PRIVATE);
    }

    switch ($sort) {
        case 'id' :
            $sort_sql = "id $dir";
            break;
        case 'render' :
            $sort_sql = "render $dir, id asc";
            break;
        case 'family' :
            $sort_sql = "family $dir, id asc";
            break;
        case 'created' :
            $sort_sql = "created $dir";
            break;
        case 'modified' :
            $sort_sql = "modified $dir, created desc";
            break;
        case 'expires' :
            $sort_sql = "expires $dir";
            break;
        default :
            $sort = 'name';
            $sort_sql = "name $dir, id asc";
            break;
    }

    $switch_dir = ($dir == 'desc') ? 'asc' : 'desc';

    $search = new Filter($event,
        array(
            'id' => array(
                'column' => 'txp_meta.id',
                'label'  => gTxt('id'),
                'type'   => 'integer',
            ),
            'name' => array(
                'column' => 'txp_meta.name',
                'label'  => gTxt('name'),
            ),/*
            'content_type' => array(
                'column' => 'txp_meta_fieldsets.type_id',
                'label'  => gTxt('content_type'),
                'type'   => 'find_in_set',
            ),*/
            'data_type' => array(
                'column' => 'txp_meta.data_type',
                'label'  => gTxt('data_type'),
                'type'   => 'find_in_set',
            ),
            'render' => array(
                'column' => 'txp_meta.render',
                'label'  => gTxt('render'),
            ),
            'family' => array(
                'column' => 'txp_meta.family',
                'label'  => gTxt('family'),
            ),
            'created' => array(
                'column'  => array('txp_meta.created'),
                'label'   => gTxt('created'),
            ),
            'modified' => array(
                'column'  => array('txp_meta.modified'),
                'label'   => gTxt('modified'),
            ),
            'expires' => array(
                'column'  => array('txp_meta.expires'),
                'label'   => gTxt('expires'),
            ),
        )
    );

    list($criteria, $crit, $search_method) = $search->getFilter(array(
            'id' => array('can_list' => true),
        ));

    $search_render_options = array('placeholder' => 'search');

    $searchBlock =
        n.tag(
            $search->renderForm('meta_list', $search_render_options),
            'div', array(
                'class' => 'txp-layout-4col-3span',
                'id'    => $event.'_control',
            )
        );

    $types = \Txp::get('\Textpattern\Meta\ContentType')->getItem('label', array(), 'id');

    $createBlock[] =/*
        n.tag(
            sLink('meta', 'meta_edit', gTxt('create'), 'txp-button'),
            'div', array('class' => 'txp-control-panel')
        );
*/
        form(
            graf(
                tag(gTxt('create_meta'), 'label', array('for' => 'meta_new')) . br .
                Txp::get('\Textpattern\UI\Input', 'title', 'text')->setAtts(array(
                    'id'        => 'meta_new',
                    'size'      => INPUT_REGULAR,
//                    'maxlength' => $fieldSizes['title'],
                ))->setBool('required')
            ) .
            graf(
                fInput('submit', '', gTxt('create')) .
                eInput('meta') .
                sInput('meta_edit')
            )
        );
    $createBlock = implode(n, $createBlock);
    $contentBlock = '';

    $paginator = new \Textpattern\Admin\Paginator();
    $limit = $paginator->getLimit();
    $total = safe_count('txp_meta', $criteria);

    $sql_group = "(SELECT GROUP_CONCAT(type_id) FROM ".safe_pfx('txp_meta_fieldsets')." WHERE meta_id = txp_meta.id) AS content_type";

    list($page, $offset, $numPages) = pager($total, $limit, $page);

    if ($total < 1) {
        if ($app_mode == 'json') {
            send_json_response(array());
            exit;
        }

        $contentBlock .= graf(
            span(null, array('class' => 'ui-icon ui-icon-info')).' '.
            gTxt($criteria == 1 ? 'no_meta_recorded' : 'no_results_found'),
            array('class' => 'alert-block information')
        );
    } else {
        $rs = safe_rows_start("*, $sql_group", 'txp_meta', "$criteria order by $sort_sql limit $offset, $limit");

        if ($app_mode == 'json') {
            send_json_response($rs);
            exit;
        }

        $contentBlock .= pluggable_ui('meta_ui', 'extend_controls', '', $rs);

        if ($rs && numRows($rs)) {
            $contentBlock .= n.tag_start('form', array(
                    'class'  => 'multi_edit_form',
                    'id'     => 'meta_form',
                    'name'   => 'longform',
                    'method' => 'post',
                    'action' => 'index.php',
                )).
                n.tag_start('div', array('class' => 'txp-listtables')).
                n.tag_start('table', array('class' => 'txp-list')).
                n.tag_start('thead').
                tr(
                    hCell(
                        fInput('checkbox', 'select_all', 0, '', '', '', '', '', 'select_all'),
                            '', ' class="txp-list-col-multi-edit" scope="col" title="'.gTxt('toggle_all_selected').'"'
                    ).
                    column_head(
                        'id', 'id', 'meta', true, $switch_dir, $crit, $search_method,
                            (('id' == $sort) ? "$dir " : '').'txp-list-col-id'
                    ).
                    column_head(
                        'name', 'name', 'meta', true, $switch_dir, $crit, $search_method,
                            (('name' == $sort) ? "$dir " : '').'txp-list-col-name'
                    ).
                    column_head(
                        'render', 'render', 'meta', true, $switch_dir, $crit, $search_method,
                            (('render' == $sort) ? "$dir " : '').'txp-list-col-render'
                    ).
                    column_head(
                        'family', 'family', 'meta', true, $switch_dir, $crit, $search_method,
                            (('family' == $sort) ? "$dir " : '').'txp-list-col-family'
                    ).
                    column_head(
                        'created', 'created', 'meta', true, $switch_dir, $crit, $search_method,
                            (('created' == $sort) ? "$dir " : '').'txp-list-col-created date'
                    ).
                    column_head(
                        'modified', 'modified', 'meta', true, $switch_dir, $crit, $search_method,
                            (('modified' == $sort) ? "$dir " : '').'txp-list-col-modified date'
                    ).
                    column_head(
                        'expires', 'expires', 'meta', true, $switch_dir, $crit, $search_method,
                            (('expires' == $sort) ? "$dir " : '').'txp-list-col-expires date'
                    ).
                    column_head(
                        'entity', 'content_type', 'meta', false, $switch_dir, $crit, $search_method,
                            (('content_type' == $sort) ? "$dir " : '').'txp-list-col-content-type'
                    )
                ).
                n.tag_end('thead').
                n.tag_start('tbody');

            $validator = new Validator();

            while ($a = nextRow($rs)) {
                extract($a, EXTR_PREFIX_ALL, 'meta');

                $edit_url = array(
                    'event'         => 'meta',
                    'step'          => 'meta_edit',
                    'id'            => $meta_id,
                    'sort'          => $sort,
                    'dir'           => $dir,
                    'page'          => $page,
                    'search_method' => $search_method,
                    'crit'          => $crit,
                );

/*
TODO: constraints
                $validator->setConstraints(array(new CategoryConstraint($meta_category, array('type' => 'meta'))));
                $vc = $validator->validate() ? '' : ' error';
*/
                $meta_labels = array();

                foreach (do_list_unique($meta_content_type) as $_ct) {
                    $meta_labels[$_ct] = eLink('entity', 'entity_edit', 'id', $_ct, isset($all_content_types[$_ct]) ? txpspecialchars($all_content_types[$_ct]) : $_ct);
                }

                $meta_labels = $meta_labels ? tag(
                        tag(implode(sp, array_keys($meta_labels)), 'summary').
                        join(br, $meta_labels) . n,
                        'details'
                    ) : '';

                $contentBlock .= tr(
                    td(
                        fInput('checkbox', 'selected[]', $meta_id), '', 'txp-list-col-multi-edit'
                    ).
                    hCell(
                        href($meta_id, $edit_url, ' title="'.gTxt('edit').'"'), '', ' class="txp-list-col-id" scope="row"'
                    ).
                    td(
                        href(txpspecialchars($meta_name), $edit_url, ' title="'.gTxt('edit').'"'), '', 'txp-list-col-name'
                    ).
                    td(
                        txpspecialchars($meta_render), '', 'txp-list-col-render'
                    ).
                    td(
                        txpspecialchars($meta_family), '', 'txp-list-col-family'
                    ).
                    td(
                        txpspecialchars($meta_created), '', 'txp-list-col-created date'
                    ).
                    td(
                        txpspecialchars($meta_modified), '', 'txp-list-col-modified date'
                    ).
                    td(
                        txpspecialchars($meta_expires), '', 'txp-list-col-expires date'
                    ).
                    td(
                        $meta_labels, '', 'txp-list-col-content-type'
                    )
                );

            }

            $contentBlock .= n.tag_end('tbody').
                n.tag_end('table').
                n.tag_end('div').
                meta_multiedit_form($page, $sort, $dir, $crit, $search_method).
                tInput().
                n.tag_end('form');
        }
    }

    $pageBlock = $paginator->render().
        nav_form($event, $page, $numPages, $sort, $dir, $crit, $search_method, $total, $limit);

    $table = new \Textpattern\Admin\Table($event);
    echo $table->render(compact('total', 'crit'), $searchBlock, $createBlock, $contentBlock, $pageBlock);
}

function meta_render_select_options($renderers, $optionableRenderers)
{
    $optionless = array();
    $optionable = array();

    foreach (array_keys($renderers) as $renderer) {
        if (!in_array($renderer, $optionableRenderers, true)) {
            $optionless[$renderer] = $renderer;
        } else {
            $optionable[$renderer] = $renderer;
        }
    }

    if (!$optionless || !$optionable) {
        return $optionless + $optionable;
    }

    return array_merge($optionless, array(array()), $optionable);
}

function meta_data_type_input($name, $value, $dataType, $id)
{
    $inputTypes = Txp::get('\Textpattern\Meta\DataType')->getInputTypes();
    $input = isset($inputTypes[$dataType]) ? $inputTypes[$dataType] : array('type' => 'text');
    $isDefault = $name === 'default';

    if ($dataType === 'datetime' && is_scalar($value) && $value !== '') {
        $value = str_replace(' ', 'T', substr((string)$value, 0, 16));
    }

    if ($input['type'] === 'textarea') {
        $control = text_area($name, 0, 0, $value, $id);
    } else {
        $atts = array('name' => $name);

        if (isset($input['step'])) {
            $atts['step'] = $input['step'];
        }

        $control = fInput($input['type'], $atts, txpspecialchars($value), '', '', '', INPUT_REGULAR, '', $id);
    }

    return $isDefault ? tag($control, 'div', array('id' => 'meta-default-input')) : $control;
}

function meta_option_input_row($valueId, $value, $label, $dataType)
{
    $valueId = (string)$valueId;
    $valueInputId = 'option-value-'.$valueId;
    $labelInputId = 'option-label-'.$valueId;

    return tag(
        tag(
            meta_data_type_input('options[value]['.$valueId.']', $value, $dataType, $valueInputId),
            'td',
            array('class' => 'edit-meta-option-value')
        ).
        tag(
            fInput('text', 'options[label]['.$valueId.']', txpspecialchars($label), '', '', '', INPUT_REGULAR, '', $labelInputId),
            'td',
            array('class' => 'edit-meta-option-label')
        ).
        tag(
            tag(gTxt('remove'), 'button', array('type' => 'button', 'class' => 'txp-button edit-meta-option-remove')),
            'td',
            array('class' => 'edit-meta-option-actions')
        ),
        'tr',
        array('class' => 'edit-meta-option', 'data-index' => $valueId)
    );
}

/**
 * Renders and outputs the meta editor panel.
 *
 * @param string|array $message The activity message
 */

function meta_edit($message = '')
{
    global $vars, $event, $step, $txp_user, $all_content_types, $all_data_types, $all_render_types;

    pagetop(gTxt('tab_meta'), $message);

    extract(array_map('assert_string', gpsa($vars)));

    $dataTypeObj = Txp::get('\Textpattern\Meta\DataType');
    $data_types = $dataTypeObj->getDataTypes();
    $render_types = $dataTypeObj->getRenderers();

    $textfilter_types = $dataTypeObj->getBy('textfilter');
    $option_types = $dataTypeObj->getBy('options');
    $delimited_types = $dataTypeObj->getBy('delimited');

    $is_edit = ($id && $step === 'meta_edit');
    $default = '';
    $label_ref = gps('title');
    $name = str_replace('-', '_', strtolower(sanitizeForUrl($label_ref)));
    $help_ref = '';
    $inline_help_ref = '';
    $option_query = '';
    $option_query_present = false;
    $options = $content_types = array();

    $rs = array();

    if ($is_edit) {
        $id = assert_int($id);
        $cf = new Field($id);
        $rs = $cf->get();

        if ($rs) {
            if (!has_privs('meta')) {
                meta_list(gTxt('restricted_area'));

                return;
            }

            extract($rs);

            if ($render === 'virtual') {
                $render = 'textArea';
                $data_type = 'virtual';
            }

            $label_ref = $cf->getLabelReference($id, 0);
            $help_ref = $cf->getHelpReference($id, 0);
            $inline_help_ref = $cf->getHelpReference($id, 0, 'inline');
            $has_textfilter = ($textfilter !== null && isset($render_types[$render]) && $render_types[$render]['textfilter'] !== '');
//            $table_name = 'txp_meta_value_' . txpspecialchars($data_type);
            $ts = safe_strtotime((string)$created);

            $default = $cf->get('default');
            $options = $cf->get('options');
            $option_query = $cf->get('option_query');
            $option_query_present = $option_query !== '';
            $content_types = safe_column_num('type_id', 'txp_meta_fieldsets', "meta_id = $id");
        }

        if (!isset($data_type) || !isset($all_data_types[$data_type])) {
            $data_type = $dataTypeObj->getDefaultType($render);
        }
    } else {
        $render = 'textInput';
        $data_type = $dataTypeObj->getDefaultType($render);
    }

    $textfilter_map = implode("','", $textfilter_types);
    $delimiter_map = implode("','", $delimited_types);
    $option_map = implode("','", $option_types);
    $renderers_by_data_type = json_encode($dataTypeObj->getRenderersByDataType(), TEXTPATTERN_JSON);
    $value_input_types = json_encode($dataTypeObj->getInputTypes(), TEXTPATTERN_JSON);

    if (has_privs('meta')) {
        $optionRows = '';
        $nextOptionIndex = 0;
        $optionRowsData = $options ? $options : array(array('value_id' => 0, 'name' => '', 'label' => ''));

        foreach ($optionRowsData as $opt) {
            $valueId = isset($opt['value_id']) ? (int)$opt['value_id'] : $nextOptionIndex;
            $optionRows .= meta_option_input_row($valueId, $opt['name'], $opt['label'], $data_type);
            $nextOptionIndex = max($nextOptionIndex, $valueId + 1);
        }

        $optionsHeader = tag(
            tag(gTxt('value'), 'th', array('scope' => 'col')).
            tag(gTxt('label'), 'th', array('scope' => 'col')).
            tag(gTxt('remove'), 'th', array('scope' => 'col')),
            'tr'
        );
        $optionsFooter = tag(
            tag(
                tag(gTxt('add'), 'button', array('type' => 'button', 'class' => 'txp-button edit-meta-option-add')),
                'td',
                array('colspan' => 3)
            ),
            'tr'
        );
        $optionsTable = tag(
            tag($optionsHeader, 'thead').
            tag($optionRows, 'tbody', array('class' => 'edit-meta-options-rows')).
            tag($optionsFooter, 'tfoot'),
            'table',
            array('class' => 'txp-list edit-meta-options-table')
        );
        $optionsInput = tag(
            tag(gTxt('options'), 'legend').
            n.tag(
                n.tag_void('input', array(
                    'class'   => 'checkbox'.($option_query_present ? ' active' : ''),
                    'id'      => 'option_query_present',
                    'type'    => 'checkbox',
                    'checked' => $option_query_present,
                    'value'   => '1',
                )).
                n.tag(gTxt('db_query'), 'label', array('for' => 'option_query_present')),
                'div',
                array('class' => 'edit-meta-option-query-toggle')
            ).
            n.tag(
                text_area('option_query', 0, 0, $option_query, 'option_query'),
                'div',
                array('class' => 'edit-meta-option-query')
            ).
            $optionsTable,
            'fieldset',
            array(
                'id' => 'options',
                'class' => 'txp-form-field edit-meta-options',
                'data-next-index' => $nextOptionIndex,
            )
        );

        $caption = gTxt(($is_edit) ? 'edit' : 'create');
        $helpTxt = (gTxt($help_ref) === $help_ref) ? '' : gTxt($help_ref);
        $inlineHelpTxt = (gTxt($inline_help_ref) === $inline_help_ref) ? '' : gTxt($inline_help_ref);

        echo form(
            hed($caption, 2).
            inputLabel(
                'labelStr',
                fInput('text', 'labelStr', gTxt($label_ref), '', '', '', INPUT_REGULAR, '', 'labelStr'),
                'label', '', array('class' => 'txp-form-field edit-meta-label')
            ).
            inputLabel(
                'name',
                fInput('text', 'name', txpspecialchars($name), '', '', '', INPUT_REGULAR, '', 'name'),
                'name', '', array('class' => 'txp-form-field edit-meta-name')
            ).
            inputLabel(
                'family',
                fInput('text', 'family', txpspecialchars($family), '', '', '', INPUT_REGULAR, '', 'family'),
                'family', '', array('class' => 'txp-form-field edit-meta-family')
            ).
            inputLabel(
                'content_types',
                selectInput('content_types', $all_content_types, $content_types, false, '', 'content_types'),
                'content_type', '', array('class' => 'txp-form-field edit-meta-content-type')
            ).
            inputLabel(
                'data_type',
                selectInput('data_type', $all_data_types, $data_type, false, '', 'data_type'),
                'data_type', '', array('class' => 'txp-form-field edit-meta-data-type')
            ).
            inputLabel(
                'render',
                selectInput('render', meta_render_select_options($render_types, $option_types), $render, false, '', 'render'),
                'render', '', array('class' => 'txp-form-field edit-meta-render')
            ).
            inputLabel(
                'textfilter',
                pref_text('textfilter', $textfilter, 'textfilter'),
                'textfilter', '', array('class' => 'txp-form-field edit-meta-textfilter')
            ).
            inputLabel(
                'default',
                meta_data_type_input('default', $default, $data_type, 'default'),
                'default', '', array('class' => 'txp-form-field edit-meta-default')
            ).
            inputLabel(
                'created',
                fInput('datetime-local', 'created', txpspecialchars($created), '', '', '', INPUT_REGULAR, '', 'created'),
                'created', '', array('class' => 'txp-form-field edit-meta-created')
            ).n.tag(
                checkbox('reset_time', '1', $reset_time, '', 'reset_time').
                n . tag(gTxt('reset_time'), 'label', array('for' => 'reset_time')),
                'div', array('class' => 'txp-form-field-shim reset-time')
            ).
            inputLabel(
                'expires',
                fInput('datetime-local', 'expires', txpspecialchars($expires), '', '', '', INPUT_REGULAR, '', 'expires'),
                'expires', '', array('class' => 'txp-form-field edit-meta-expires')
            ).
            n.tag(
                checkbox('expire_now', '1', $expire_now, '', 'expire_now').
                n . tag(gTxt('set_expire_now'), 'label', array('for' => 'expire_now')),
                'div', array('class' => 'txp-form-field-shim expire-now')
            ).
            inputLabel(
                'help',
                text_area('help', 0, 0, $helpTxt, 'help'),
                'help', '', array('class' => 'txp-form-field edit-meta-help')
            ).
            inputLabel(
                'inline_help',
                text_area('inline_help', 0, 0, $inlineHelpTxt, 'inline_help'),
                'inline_help', '', array('class' => 'txp-form-field edit-meta-inline-help')
            ).
            inputLabel(
                'delimiter',
                fInput('text', 'delimiter', txpspecialchars($delimiter), '', '', '', INPUT_SMALL, '', 'delimiter'),
                'delimiter', '', array('class' => 'txp-form-field edit-meta-delimiter')
            ).
            $optionsInput.

            pluggable_ui('meta_ui', 'extend_detail_form', '', $rs).
            graf(
                sLink('meta', '', gTxt('cancel'), 'txp-button').
                fInput('submit', '', gTxt('save'), 'publish'),
                array('class' => 'txp-edit-actions')
            ).
            eInput('meta').
            sInput('meta_save_ui').
            hInput('id', $id).
            hInput('search_method', gps('search_method')).
            hInput('crit', gps('crit'))/*.
            hInput('render_orig', $render).
            hInput('name_orig', $name)*/
        , '', '', 'post', 'txp-edit', '', 'meta_details');

        echo script_js(<<<EOJS
var textfilter_map = ['{$textfilter_map}'];
var delimiter_map = ['{$delimiter_map}'];
var option_map = ['{$option_map}'];
var renderersForDataType = {$renderers_by_data_type};
var metaValueInputTypes = {$value_input_types};
EOJS
        );
    }
}

/**
 * Perform the save operation from the Textpattern interface.
 *
 * Handles redrawing the screen after save, whereas meta_save()
 * itself just handles the DB interaction, for a cleaner separation
 * of responsibilities and making it easier for plugins to hook into.
 */

function meta_save_ui()
{
    $message = meta_save();
    meta_list($message);
}

/**
 * Saves the custom field configuration to the DB.
 *
 * Reads in content to save from POST.
 *
 * @return string|array Success/Fail message
 */
function meta_save()
{
    global $vars, $txp_user;

    $message = '';

    if (!has_privs('meta')) {
        $message = gTxt('restricted_area');
    } else {
        $varray = array_map('assert_string', gpsa($vars));

        if ($varray['name'] === '') {
            $message = array(gTxt('meta_empty'), E_ERROR);
        } else {
            $varray['name_orig'] = ps('name_orig');
            $varray['render_orig'] = ps('render_orig');

            $default = gps('default');

            if (!is_scalar($default)) {
                $message = array(gTxt('meta_save_failed'), E_ERROR);
            } else {
                $varray['default'] = (string)$default;

                if (ps('option_query', null) !== null) {
                    $varray['option_query'] = ps('option_query');
                } else {
                    unset($varray['option_query']);

                    if (ps('options', null) !== null) {
                        $options = ps('options');

                        if (!is_array($options)) {
                            $message = array(gTxt('meta_save_failed'), E_ERROR);
                        } else {
                            $varray['options'] = $options;
                        }
                    }
                }
            }

            if ($varray['id']) {
                $varray['id'] = assert_int($varray['id']);
            }

            if ($message === '') {
                $cf = new Field($varray['id']);
                $message = $cf->save($varray);
            }
/*
            if ($id) {
                $_POST['id'] = $id;
                $message = gTxt('meta_saved');
            }*/
        }
    }

    return $message;
}

// -------------------------------------------------------------

function meta_change_pageby()
{
    Txp::get('\Textpattern\Admin\Paginator')->change();
    meta_list();
}

// -------------------------------------------------------------

function meta_multiedit_form($page, $sort, $dir, $crit, $search_method)
{
    global $all_content_types, $all_render_types;

//    $content_types = $all_content_types ? selectInput('content_type', $all_content_types, '') : '';
    $render_types = $all_render_types ? selectInput('render', $all_render_types, '') : '';

    $methods = array(
//        'changecontenttype' => array('label' => gTxt('changecontenttype'), 'html' => $content_types),
        'changerendertype'  => array('label' => gTxt('changerendertype'), 'html' => $render_types),
        'delete'            => gTxt('delete'),
    );
/*
    if (!$content_types) {
        unset($methods['changecontenttype']);
    }
*/
    if (!$render_types) {
        unset($methods['changerendertype']);
    }

    return multi_edit($methods, 'meta', 'meta_multi_edit', $page, $sort, $dir, $crit, $search_method);
}

// -------------------------------------------------------------

function meta_multi_edit()
{
    global $txp_user, $all_content_types, $all_render_types;

    $selected = ps('selected');

    if (!$selected or !is_array($selected)) {
        meta_list();

        return;
    }

    $selected = array_map('assert_int', $selected);
    $method   = ps('edit_method');
    $changed  = array();
    $key = '';

    switch ($method) {
        case 'delete':
            if (has_privs('meta')) {
                foreach ($selected as $id) {
                    if (Txp::get('\Textpattern\Meta\Field', $id)->delete()) {
                        $changed[] = $id;
                    }
                }
            }

            if ($changed) {
                safe_delete('txp_meta_fieldsets', 'meta_id in ('.join(',', $changed).')');
                callback_event('meta_deleted', '', 0, $changed);
            }

            $key = '';
            break;
/*        case 'changecontenttype':
            $val = ps('content_type');

            if (in_array($val, $all_content_types)) {
                $key = 'content_type';
            }
            break;*/
        case 'changerendertype':
            $val = ps('render');

            if (in_array($val, $all_render_types)) {
                $key = 'render';
            }
            break;
        default:
            $key = '';
            $val = '';
            break;
    }
/*
// Todo when save is refactored to put the atomic insert/update + create-if-not-exists
// into its own function.
    if ($selected && $key) {
        foreach ($selected as $id) {
            if (safe_update('txp_meta', "$key = '".doSlash($val)."'", "id = $id")) {
                $changed[] = $id;
            }
        }
    }

    if ($changed) {
        update_lastmod(); // Needed?

        meta_list(gTxt(
            ($method == 'delete' ? 'meta_deleted' : 'meta_updated'),
            array(($method == 'delete' ? '{list}' : '{name}') => join(', ', $changed))));

        return;
    }
*/
    meta_list(gTxt(
        ($method == 'delete' ? 'meta_deleted' : 'meta_updated'),
        array(($method == 'delete' ? '{list}' : '{name}') => join(', ', $changed))));
}
