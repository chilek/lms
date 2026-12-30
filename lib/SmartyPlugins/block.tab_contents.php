<?php

/**
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_block_tab_contents($params, $content, $template, $repeat)
{
    if (!$repeat) {
        $id = $params['id'] ?? null;
        $class = $params['class'] ?? null;

        return '
			<div class="lms-ui-tab-contents lms-ui-multi-check' . ($class ? ' ' . $class : '')
                . '"' . ($id ? ' id="' . $id . '"' : '') . ' style="display: none;">'
                . $content . '
			</div>
			<script>
		        (function() {
		            var state = getStorageItem("' . $id . '", "local");
		            if (state == "1") {
		                $("#' . $id . '").show()
		            } else {
                        if (getCookie("' . $id . '") == "1") {
                            $("#' . $id . '").show();
                            setCookie("' . $id . '", "0", "0");
                            setStorageItem("' . $id . '", "1", "local");
                        }
		            }
		        })();
			</script>';
    }
}
