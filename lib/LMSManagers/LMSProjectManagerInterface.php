<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * LMSProjectManagerInterface
 *
 */
interface LMSProjectManagerInterface
{
    public function CleanupProjects();

    public function GetProjects();

    public function GetProject($id);

    public function GetProjectName($id);

    public function GetProjectByName($name);

    public function ProjectByNameExists($name);

    public function AddProject($project);

    public function DeleteProject($id);

    public function UpdateProject($id, $project);

    public function GetProjectType($id);
}
