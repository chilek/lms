<?php

/**
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_function_event_time_selection($params, $template)
{
    $field_prefix = $params['field_prefix'] ?? 'event';
    $begin = $params['begin'] ?? '';
    $end = $params['end'] ?? '';
    $whole_days = isset($params['wholedays']) && $params['wholedays'];
    $allow_past_date = !isset($params['allow_past_date']) || !empty($params['allow_past_date']);

    $legend_code = '<div class="lms-ui-event-time-legend">';
    for ($i = 0; $i <= 22; $i += 2) {
        $legend_code .= '<div class="lms-ui-event-time-legend-label">' . sprintf('%02d', $i) . ':00 &#8212;</div>
						<div class="lms-ui-event-time-legend-scale">-</div>';
    }
    $legend_code .= '</div>';

    return '
		<div class="lms-ui-event-time-container">
			<div class="lms-ui-event-time-top-panel">
				<div class="lms-ui-event-time-period">
					<div class="lms-ui-event-time-date">
						' . trans("Begin:") . ' <INPUT type="text" id="event-start" placeholder="' . trans("yyyy/mm/dd hh:mm")
                            . '" name="' . $field_prefix . '[begin]" value="' . htmlspecialchars($begin) . '" size="14" ' .
                            LMSSmartyPlugins::tipFunction(array(
                                'class' => 'calendar-time',
                                'text' => 'Enter date in YYYY/MM/DD hh:mm format (empty field means today) or click to choose it from calendar',
                                'trigger' => 'begin',
                            ), $template)
                            . ' required>
					</div>
					<div class="lms-ui-event-time-date">
						' . trans("End:") . ' <INPUT type="text" id="event-end" placeholder="' . trans("yyyy/mm/dd hh:mm")
                            . '" name="' . $field_prefix . '[end]" value="' . htmlspecialchars($end) . '" size="14" ' .
                            LMSSmartyPlugins::tipFunction(array(
                                'class' => 'calendar-time',
                                'text' => 'Enter date in YYYY/MM/DD hh:mm format (empty field means today) or click to choose it from calendar',
                                'trigger' => 'end',
                            ), $template)
                            . '>
					</div>
				</div>
				<div class="lms-ui-event-whole-days">
					<label>
						<input type="checkbox" class="lms-ui-event-whole-days-checkbox" name="' . $field_prefix . '[wholedays]" value="1"
							' . ($whole_days ? 'checked' : '') . '>
							' . trans("whole days") . '
					</label>
				</div>
			</div>
			<div class="lms-ui-event-time-bottom-panel">'
                . $legend_code .
                '<div class="lms-ui-event-time-slider"></div>
			</div>
		</div>
		<script>

			$(function() {
				new eventTimeSlider({
					\'start-selector\': \'#event-start\',
					\'end-selector\': \'#event-end\',
					\'slider-selector\': \'.lms-ui-event-time-slider\',
					\'max\': 1410,
					\'step\': lmsSettings.eventTimeStep,
					\'allow-past-date\': ' . ($allow_past_date ? 'true' : 'false') . '
				});
			});

		</script>';
}
