<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

// Smarty extensions

function _smarty_block_box($params, $content, $template, &$repeat)
{
    if (!$repeat && isset($content)) {
        if (isset($params['title'])) {
            $title = trans(array_merge(array($params['title']), $params));
        } else {
            $title = '';
        }

        $style = ConfigHelper::getConfig('userpanel.style', 'default');

        if (file_exists('style/' . $style . '/box.html')) {
            $file = 'style/' . $style . '/box.html';
        } elseif (file_exists('style/default/box.html')) {
            $file = 'style/default/box.html';
        }

        $template->assignGlobal('boxtitle', $title);
        $template->assignGlobal('boxcontent', $content);

        return $template->smarty->fetch(USERPANEL_DIR . DIRECTORY_SEPARATOR . $file);
    }
}

function _smarty_function_stylefile($params, $template)
{
    $style = ConfigHelper::getConfig('userpanel.style', 'default');

    if (file_exists('style/' . $style . '/style.css')) {
        return 'style/' . $style . '/style.css';
    }

    if (file_exists('style/default/style.css')) {
            return 'style/default/style.css';
    }
}

function _smarty_function_body($params, $template)
{
    $style = ConfigHelper::getConfig('userpanel.style', 'default');

    if (file_exists('style/' . $style . '/body.html')) {
        $file = 'style/' . $style . '/body.html';
    } elseif (file_exists('style/default/body.html')) {
        $file = 'style/default/body.html';
    }

    return $template->smarty->fetch(USERPANEL_DIR . DIRECTORY_SEPARATOR . $file);
}

function _smarty_function_userpaneltip($params, $template)
{
    $repeat = false;
    $text = trans(array_merge(isset($params['test']) ? array($params['text']) : array(), $params));

    $tpl = $template->getTemplateVars('error');
    if (isset($params['trigger']) && isset($tpl[$params['trigger']])) {
        $error = str_replace("'", '\\\'', $tpl[$params['trigger']]);
        $error = str_replace('"', '&quot;', $error);
        $error = str_replace("\r", '', $error);
        $error = str_replace("\n", '<BR>', $error);
    }

    $text = str_replace('\'', '\\\'', $text);
    $text = str_replace('"', '&quot;', $text);
    $text = str_replace("\r", '', $text);
    $text = str_replace("\n", '<BR>', $text);

    if (isset($params['class'])) {
        $class = $params['class'];
        unset($params['class']);
    } else {
        $class = '';
    }

    if (ConfigHelper::getConfig('userpanel.style') == 'bclean') {
        $result = ' class="' . (empty($class) ? '' : $class)
            . (isset($params['trigger']) && isset($tpl[$params['trigger']])
                ? (isset($params['bold']) && $params['bold'] ? ' alert bold' : ' alert')
                : (isset($params['bold']) && $params['bold'] ? ' bold' : ''))
            . '" ';
    } elseif (ConfigHelper::getConfig('userpanel.hint') == 'classic') {
        if (isset($params['trigger']) && isset($tpl[$params['trigger']])) {
            $result = ' onmouseover="return overlib(\'<b><span style=&quot;color: red&quot;>' . $error . '</span></b>\',HAUTO,VAUTO,OFFSETX,15,OFFSETY,15);" onmouseout="nd();" ';
        } elseif ($params['text'] != '') {
            $result = 'onmouseover="return overlib(\'' . $text . '\',HAUTO,VAUTO,OFFSETX,15,OFFSETY,15);" onmouseout="nd();"';
        }
        $result .= ' class="' . (empty($class) ? '' : $class)
            . (isset($params['trigger']) && isset($tpl[$params['trigger']]) ? ($params['bold'] ? ' alert bold' : ' alert') : ($params['bold'] ? ' bold' : ''))
            . '" ';
    } elseif (ConfigHelper::getConfig('userpanel.hint') == 'none') {
        $result = "";
    } else {
        if (isset($params['trigger']) && isset($tpl[$params['trigger']])) {
            $result = "onmouseover=\"javascript:displayhint('<span style=&quot;color: red&quot;>" . $error . "</span>')\" onmouseout=\"javascript:hidehint()\" ";
        } else {
            $result = "onmouseover=\"javascript:displayhint('" . $text . "')\" onmouseout=\"javascript:hidehint()\" ";
        }
        $result .= ' class="' . (empty($class) ? '' : $class)
            . (isset($params['trigger']) && isset($tpl[$params['trigger']]) ? ($params['bold'] ? ' alert bold' : ' alert') : ($params['bold'] ? ' bold' : ''))
            . '" ';
    }

    return $result;
}

function _smarty_function_img($params, $template)
{
    global $_GET;

    $style = ConfigHelper::getConfig('userpanel.style', 'default');

    if (file_exists('modules/' . $_GET['m'] . '/style/' . $style . '/' . $params['src'])) {
        $file = 'modules/' . $_GET['m'] . '/style/' . $style . '/' . $params['src'];
    } elseif (file_exists('modules/' . $_GET['m'] . '/style/default/' . $params['src'])) {
            $file = 'modules/' . $_GET['m'] . '/style/default/' . $params['src'];
    } elseif (file_exists('style/' . $style . '/' . $params['src'])) {
        $file = 'style/' . $style . '/' . $params['src'];
    } elseif (file_exists('style/default/' . $params['src'])) {
            $file = 'style/default/' . $params['src'];
    } elseif (preg_match('/^https?:\/\//i', $params['src'])) {
        $file = $params['src'];
    } else {
        $file = 'img/' . $params['src'];
    }

    $result  = '<img ';
    $result .= 'src="' . $file . '" ';

    $repeat = false;
    if (isset($params['alt'])) {
        $result .= 'alt="' . trans($params['alt']) . '" ';
    } else {
        $result .= 'alt="" ';
    }

    if (isset($params['text'])) {
        $text = trans(array_merge(array($params['text']), $params));

        $tpl = $template->getTemplateVars('error');
        $error = str_replace("'", '\\\'', $tpl[$params['trigger']]);
        $error = str_replace('"', '&quot;', $error);
        $error = str_replace("\r", '', $error);
        $error = str_replace("\n", '<BR>', $error);

        $text = str_replace('\'', '\\\'', $text);
        $text = str_replace('"', '&quot;', $text);
        $text = str_replace("\r", '', $text);
        $text = str_replace("\n", '<BR>', $text);

        if (ConfigHelper::getConfig('userpanel.hint')=='classic') {
            if ($tpl[$params['trigger']]) {
                $result .= 'onmouseover="return overlib(\'<b><span style=&quot;color: red&quot;>' . $error . '</span></b>\',HAUTO,VAUTO,OFFSETX,15,OFFSETY,15);" onmouseout="nd();" ';
            } elseif ($params['text'] != '') {
                $result .= 'onmouseover="return overlib(\'' . $text . '\',HAUTO,VAUTO,OFFSETX,15,OFFSETY,15);" onmouseout="nd();" ';
            }
            $result .= ($tpl[$params['trigger']] ? ($params['bold'] ? ' class="alert bold" ' : ' class="alert" ') : ($params['bold'] ? ' class="bold" ' : ''));
        } elseif (ConfigHelper::getConfig('userpanel.hint')=='none') {
            $result .= ' ';
        } else {
            $result .= "onmouseover=\"javascript:displayhint('" . $text . "')\" onmouseout=\"javascript:hidehint()\" ";
        }
    }

    if ($params['width']) {
        $result .= 'width="' . $params['width'] . '" ';
    }
    if ($params['height']) {
        $result .= 'height="' . $params['height'] . '" ';
    }
    if (isset($params['style'])) {
        $result .= 'style="' . $params['style'] . '" ';
    }
    if (isset($params['border'])) {
        $result .= 'border="' . $params['border'] . '" ';
    }

    $result .= '/>';

    return $result;
}

// register the resource name "module"
$SMARTY->registerResource('module', new Smarty_Resource_Userpanel_Module());

$SMARTY->registerPlugin('block', 'box', '_smarty_block_box');
$SMARTY->registerPlugin('function', 'userpaneltip', '_smarty_function_userpaneltip');
$SMARTY->registerPlugin('function', 'img', '_smarty_function_img');
$SMARTY->registerPlugin('function', 'body', '_smarty_function_body');
$SMARTY->registerPlugin('function', 'stylefile', '_smarty_function_stylefile');
