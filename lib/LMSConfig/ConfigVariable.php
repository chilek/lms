<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * ConfigVariable
 *
 * @author Maciej Lew <maciej.lew.1987@gmail.com>
 */
class ConfigVariable
{
    /**
     * @var string Variable name
     */
    protected $name;
    
    /**
     * @var string Variable value
     */
    protected $value;
    
    /**
     * @var string Variable comment
     */
    protected $comment;
    
    /**
     * Constructs config variable
     *
     * @param string $name Variable name
     * @param string $value Variable value
     * @param string $comment Variable comment
     */
    public function __construct($name, $value, $comment = null)
    {
        $this->name = $name;
        $this->value = $value;
        $this->comment = $comment;
    }
    
    /**
     * Returns variable name
     *
     * @return string
     */
    public function getVariable()
    {
        return $this->name;
    }

    /**
     * Returns variable value
     *
     * @return string
     */
    public function getValue()
    {
        return $this->value;
    }

    /**
     * Returns variable comment
     *
     * @return string
     */
    public function getComment()
    {
        return $this->comment;
    }
}
