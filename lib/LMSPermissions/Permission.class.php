<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

class Permission
{
    public const REGEXP_ALLOW = 1;
    public const REGEXP_DENY = 2;

    public const MENU_ALL = 1;

    private $name;
    private $label;
    private $allow_regexps;
    private $deny_regexps;
    private $allow_menu_items;
    private $deny_menu_items;

    public function __construct(
        $name,
        $label,
        $allow_regexp = null,
        $deny_regexp = null,
        $allow_menu_items = null,
        $deny_menu_items = null
    ) {
        $this->name = $name;
        $this->label = $label;
        $this->allow_regexps = isset($allow_regexp) ? array($allow_regexp) : array();
        $this->deny_regexps = isset($deny_regexp) ? array($deny_regexp) : array();
        $this->allow_menu_items = $allow_menu_items ?? array();
        $this->deny_menu_items = $deny_menu_items ?? array();
    }

    public function getName()
    {
        return $this->name;
    }

    public function getLabel()
    {
        return $this->label;
    }

    public function addRegExp($regexp, $mode)
    {
        if (!in_array($mode, array(self::REGEXP_DENY, self::REGEXP_ALLOW))) {
            throw new Exception(__METHOD__ . ': illegal mode');
        }
        if ($mode == self::REGEXP_DENY) {
            $this->deny_regexps[] = $regexp;
        } else {
            $this->allow_regexps[] = $regexp;
        }
    }

    public function checkPermission($module, $mode)
    {
        if (!in_array($mode, array(self::REGEXP_DENY, self::REGEXP_ALLOW))) {
            throw new Exception(__METHOD__ . ': illegal mode');
        }
        $regexps = $mode == self::REGEXP_DENY ? $this->deny_regexps : $this->allow_regexps;
        $result = false;
        foreach ($regexps as $regexp) {
            $result |= ((bool) preg_match("/$regexp/i", $module));
        }
        return $result;
    }

    public function getMenuPermissions()
    {
        return array(
            'allow_menu_items' => $this->allow_menu_items,
            'deny_menu_items' => $this->deny_menu_items,
        );
    }

    public function addMenuPermissions(array $menuPermissions)
    {
        if (isset($menuPermissions['allow_menu_items'])) {
            $this->allow_menu_items = array_merge($this->allow_menu_items, $menuPermissions['allow_menu_items']);
        }
        if (isset($menuPermissions['deny_menu_items'])) {
            $this->deny_menu_items = array_merge($this->deny_menu_items, $menuPermissions['deny_menu_items']);
        }
    }

    public function setMenuPermissions(array $menuPermissions)
    {
        $this->allow_menu_items = $menuPermissions['allow_menu_items'] ?? array();
        $this->deny_menu_items = $menuPermissions['deny_menu_items'] ?? array();
    }
}
