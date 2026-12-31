/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2020 LMS Developers
 *
 *  Please, see the doc/AUTHORS for more information about authors!
 *
 *  This program is free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License Version 2 as
 *  published by the Free Software Foundation.
 *
 *  This program is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  You should have received a copy of the GNU General Public License
 *  along with this program; if not, write to the Free Software
 *  Foundation, Inc., 59 Temple Place - Suite 330, Boston, MA 02111-1307,
 *  USA.
 *
 *  $Id$
 */

var elementsToInitiate = 0;

function savePersistentSettings(data) {
	return $.ajax('?m=persistentsetting', {
		async: true,
		method: 'POST',
		data: data,
		dataType: 'json',
		error: function(jqXHR, textStatus, errorThrown) {
			if (errorThrown != 'abort') {
				alert($t('AJAX: Error during persistent setting save on server:') + ' ' + errorThrown);
			}
		}
	});
}

function saveCurrentDivision(data) {
	return $.ajax('?m=currentdivision', {
		async: true,
		method: 'POST',
		data: data,
		dataType: 'json',
		error: function(jqXHR, textStatus, errorThrown) {
			if (errorThrown != 'abort') {
				alert($t('AJAX: Error during persistent setting save on server:') + ' ' + errorThrown);
			}
		}
	});
}

var dataTablesLanguage = {};
$.ajax("js/jquery-datatables-i18n/" + lmsSettings.language + ".json", {
	method: "GET",
	success: function(data, textStatus, jqXHR) {
		dataTablesLanguage = data;
	}
});

jQuery.cachedScript = function(url, options) {
	options = $.extend( options || {}, {
		dataType: "script",
		cache: true,
		url: url
	});
	return jQuery.ajax(options);
}

jQuery.fn.extend({
	autoHeight: function () {
		function autoHeight_(element) {
			return jQuery(element)
				.css({ 'height': 'auto', 'overflow-y': 'hidden' })
				.height(element.scrollHeight);
		}
		return this.each(function() {
			autoHeight_(this).on('input lms:textarea:changed', function() {
				autoHeight_(this);
			});
		});
	}
});

function show_pagecontent() {
	$('#lms-ui-spinner').hide();
	$('#lms-ui-contents').show();
	$(window).resize();
	if (location.hash.length && $(location.hash).length) {
		$(location.hash)[0].scrollIntoView();

		// workaround floating top position of menu panel and contents area
		// when url contains internal link
/*		var viewportTop = $(window).scrollTop();
		window.setTimeout(function(viewportTop) {

				$('#lms-ui-menu-panel-toggle').css('margin-top', viewportTop);
				$('#lms-ui-menu-panel').css('margin-top', viewportTop);
				$('#lms-ui-contents').css('margin-top', viewportTop);
			}, 50, viewportTop);
*/
		var contents = $('#lms-ui-contents');
		if (contents.length) {
			window.setTimeout(function() {
					contents[0].scrollIntoView();
				}, 50);
		}
	} else if (history.state) {
		window.setTimeout(function(scrollTop) {
				$('#lms-ui-module-view').scrollTop(scrollTop);
			}, 0, history.state.scrollTop);
	}
}

$.datepicker._gotoToday = function(id) {
	var target = $(id);
	var inst = this._getInst(target[0]);
	if (this._get(inst, 'gotoCurrent') && inst.currentDay) {
		inst.selectedDay = inst.currentDay;
		inst.drawMonth = inst.selectedMonth = inst.currentMonth;
		inst.drawYear = inst.selectedYear = inst.currentYear;
	} else {
		var date = new Date();
		inst.selectedDay = date.getDate();
		inst.drawMonth = inst.selectedMonth = date.getMonth();
		inst.drawYear = inst.selectedYear = date.getFullYear();
		// the below two lines are new
		this._setDateDatepicker(target, date);
		this._selectDate(id, this._getDateDatepicker(target));
	}
	this._notifyChange(inst);
	this._adjustDate(target);
}

function init_autolinker(selector) {
	$(selector).each(function() {
		$(this).html(Autolinker.link($(this).html(), { stripPrefix: false }));
	});
}

function init_multiselects(selector) {
	var multiselects = $(selector);
	if (multiselects.length) {
		multiselects.each(function() {
			new multiselect({
				id: $(this).uniqueId().attr('id'),
				defaultValue: $(this).attr('data-default-value'),
				shortenToDefaultValue: $(this).attr('data-shorten-to-default-value'),
				popupTitle: $(this).attr('data-popup-title'),
				type: $(this).attr('data-type'),
				icon: $(this).attr('data-icon'),
				button: $(this).attr('data-button'),
				clearButton: $(this).attr('data-clear-button'),
				bottom: lmsSettings.multiSelectPopupOnBottom,
				separator: $(this).attr('data-separator'),
				maxVisible: lmsSettings.multiSelectMaxVisible,
				substMessage: '— $a options selected —',
				tooltipMessage: $(this).attr('data-tooltip-message'),
				showGroupLabels: $(this).attr('data-show-group-labels')
			});
		});
	}
}

function init_datepickers(selector) {
	var options = {
		showButtonPanel: true,
		dateFormat: "yy/mm/dd",
		changeYear: true,
		beforeShow: function (input, inst) {
			if ($(input).is('[data-tooltip]')) {
				if ($(input).data('ui-tooltip')) {
					$(input).tooltip('disable');
				}
				$(this).data('input-tooltip', input);
			}
			var icon = $(input).next().find('[data-tooltip]');
			if (icon.length) {
				if (icon.data('ui-tooltip')) {
					icon.tooltip('disable');
				}
				$(this).data('icon-tooltip', icon);
			}
			setTimeout(function () {
				var btnHtml = '<button type="button" class="ui-datepicker-current ui-state-default ui-priority-secondary ' +
					'ui-corner-all lms-ui-datepicker-clear">' + $t('<!datepicker>Clear') + '</button>';
				var target = $(input);
				var widget = target.datepicker("widget");
				var buttonPane = widget.find(".ui-datepicker-buttonpane");
				if (buttonPane.find('.lms-ui-datepicker-clear').length) {
					return;
				}
				var btn = $(btnHtml);
				btn.appendTo(buttonPane);

				function click() {
					target.datepicker("setDate", '');
					setTimeout(function () {
						var buttonPane = widget.find(".ui-datepicker-buttonpane");
						if (buttonPane.find('.lms-ui-datepicker-clear').length) {
							return;
						}
						var btn = $(btnHtml);
						btn.appendTo(buttonPane);
						btn.click(click);
					}, 1);
				}

				btn.click(click);
			}, 1);
		},
		onChangeMonthYear: function (year, month, instance) {
			var input = this;
			setTimeout(function () {
				var target = $(input);
				var widget = target.datepicker("widget");
				var buttonPane = widget.find(".ui-datepicker-buttonpane");
				if (buttonPane.find('.lms-ui-datepicker-clear').length) {
					return;
				}
				var btnHtml = '<button type="button" class="ui-datepicker-current ui-state-default ui-priority-secondary ' +
					'ui-corner-all lms-ui-datepicker-clear">' + $t('<!datepicker>Clear') + '</button>';
				var btn = $(btnHtml);
				btn.appendTo(buttonPane);

				function click() {
					target.datepicker("setDate", '');
					setTimeout(function () {
						var buttonPane = widget.find(".ui-datepicker-buttonpane");
						if (buttonPane.find('.lms-ui-datepicker-clear').length) {
							return;
						}
						var btn = $(btnHtml);
						btn.appendTo(buttonPane);
						btn.click(click);
					}, 1);
				}

				btn.click(click);
			}, 1);
		},
		onClose: function (dateText, inst) {
			if ($(this).data('input-tooltip') && $(this).data('ui-tooltip')) {
				$(this).tooltip('enable');
			}
			if ($(this).data('icon-tooltip') !== undefined) {
				$(this).data('icon-tooltip').tooltip('enable');
			}
		}
	}

	if (!lmsSettings.openCalendarOnInputClick) {
		options.showOn = 'button';
		//options.buttonText = '<i class="lms-ui-icon-calendar" title="' + $t('Click here to open calendar') + '"></i>';
	}

	$(selector).each(function() {
		if ($(this).is('.hasDatepicker')) {
			return;
		}
		var that = this;
		var unix = $(this).hasClass('unix') || $(this).hasClass('lms-ui-date-unix');
		var yearRange = $(this).attr('data-year-range');
		var minDate = $(this).attr('data-min-date');
		var maxDate = $(this).attr('data-max-date');
		var value = $(this).val();
		var dt = null;
		if (unix) {
			if (parseInt(value)) {
				dt = new Date();
				dt.setTime($(this).val() * 1000);
			}
			var tselem = $(this).clone(true).removeData().attr('type', 'hidden').removeAttr('id');
			tselem.insertBefore($(this).removeAttr('name'));
			if ($(this).val() == '0') {
				$(this).val('');
			}
			$.extend(options, { altField: tselem, altFormat: $.datepicker.TIMESTAMP });
			$(this).change(function() {
				if ($(this).val() == '') {
					tselem.val('0');
				}
			});
		}
		if (yearRange) {
			options.yearRange = yearRange;
		}
		if (minDate) {
			options.minDate = new Date(minDate);
		}
		if (maxDate) {
			options.minDate = new Date(maxDate);
		}
		$(this).wrap('<div class="lms-ui-date-container"/>');
		$(this).datepicker(options).attr("autocomplete", 'off')
		if (unix) {
			//$(this).off('change').removeAttr('onchange');
			if (dt) {
				$(this).datepicker('setDate', dt);
			}
		}
		if (!lmsSettings.openCalendarOnInputClick) {
			$(this).parent().append('<a class="lms-ui-button"><i class="lms-ui-icon-calendar" title="' + $t('Click here to open calendar') + '"></i></a>');
			$(this).siblings('.lms-ui-button').click(function() {
				$(that).datepicker($('#ui-datepicker-div').is(':visible') ? 'hide' : 'show');
			});
		}

		options.altField = '';
		options.altFormat = '';

		$(this).on('change blur', function () {
			try {
				$.datepicker.parseDate('yy/mm/dd', this.value);
				$(this).removeClass('lms-ui-error')
					.get(0).setCustomValidity('');
			} catch (e) {
				$(this).addClass('lms-ui-error')
					.get(0).setCustomValidity($t('Incorrect date format!'));
			}
		});
	});
}

function initAdvancedSelects(selector) {
	$(selector).each(function () {
		if ($(this).is('.lms-ui-customer-address-select')) {
			$(this).find('option[data-icon]').each(function () {
				$(this).html('<i class="' + $(this).attr('data-icon') + '"></i>&nbsp;' + $(this).html());
			});
		}

		if ($(this).next('.chosen-container').length) {
			$(this).trigger('chosen:updated');
			return;
		}
		$(this).on('chosen:ready', function () {
			if (typeof ($(this).attr('required')) !== 'undefined') {
				$(this).next().toggleClass('lms-ui-error', RegExp("^0$").test($(this).val()) || $(this).is('.lms-ui-error'));
			}
		});

		$(this).on('chosen:showing_dropdown', function(e, data) {
			var dropdown = data.chosen.dropdown;
			dropdown.position({
				my: "left top",
				at: "left bottom",
				of: dropdown.prev()
			});
		});

		$(this).chosen($.extend({
			no_results_text: $t('No results match'),
			placeholder_text_single: $t('Select an Option'),
			placeholder_text_multiple: $t('Select Some Options'),
			display_selected_options: false,
			search_contains: true,
			disable_search_threshold: 5,
			inherit_select_classes: true,
			include_group_label_in_selected: $(this).is('.show-group-labels')
		}, $(this).attr('data-options') ? JSON.parse($(this).attr('data-options')) : {}));
		$(this).chosen().change(function (e, data) {
			if (typeof ($(this).attr('required')) !== 'undefined') {
				$(this).next().toggleClass('lms-ui-error', typeof (data) === 'undefined' || RegExp("^0?$").test(data.selected));
			}
		});
	});
}

function updateAdvancedSelects(selector) {
	$(selector).each(function() {
		$(this).trigger('chosen:updated');
	});
}

function activateAdvancedSelect(selector) {
	$(selector).trigger('chosen:activate');
}

function initAdvancedSelectsTest(selector) {
	$(selector).each(function () {
		var that = this;

		if ($(this).is('.select2-hidden-accessible')) {
			$(this).trigger('change.select2');
			return;
		}

		var options = {};
		var optionMap = {
			"allow_single_deselect": "allowClear",
			"disable_search_threshold": "minimumResultsForSearch"
		}
		var chosenOptions = $(this).attr('data-options');
		if (chosenOptions) {
			chosenOptions = JSON.parse(chosenOptions);
			$.each(chosenOptions, function (key, value) {
				if (optionMap.hasOwnProperty(key)) {
					options[optionMap[key]] = value;
				}
			});
		}

		options = $.extend(
			{},
			{
				language: lmsSettings.language,
				placeholder: $t('Select an Option'),
				minimumResultsForSearch: 5,
				width: 'auto',
				selectionCssClass: ':all:',
				dropdownAutoWidth: true,
				dropdownParent: $(that).parent(),
				tags: $(that).is('[data-tags]'),
				templateResult: function(result) {
					var select2 = $(that).data("select2");
					var search = select2.dropdown.$search;
					var term;
					var selection = $(select2.selection.$selection[0]);
					var inlineSearch = selection.find('.select2-search--inline .select2-search__field');
					if (inlineSearch.length) {
						term = inlineSearch.val();
					} else if (search) {
						term = search.val();
					} else {
						return result.text;
					}
					var reg = new RegExp(term, 'gi');
					var option = $(result.element)
					var optionText = result.text;
					var termText;
					if (term.length) {
						termText = optionText.replace(
							reg,
							function (optionText) {
								return "<em>" + optionText + "</em>";
							}
						);
					} else {
						termText = optionText;
					}
					var classes = [];
					if (option.is('.crossed')) {
						classes.push('crossed');
					}
					if (option.is('.blend')) {
						classes.push('blend');
					}
					if (option.css('display') == 'none') {
						return null;
					}
					return $('<span' + (classes.length ? ' class="' + classes.join(' ') + '"' : '') + '>' +
						(option.is("[data-icon]") ?
								'<i class="' + option.attr('data-icon') + '"></i>&nbsp'
								: ''
						) + termText + '</span>');
				},
				templateSelection: function(state) {
					if (!state.id) {
						return state.text;
					}

					var parent = $(state.element).parent();
					var option = $(state.element)
					var classes = [];
					if (option.is('.crossed')) {
						classes.push('crossed');
					}
					if (option.is('.blend')) {
						classes.push('blend');
					}
					return $(
						'<span'  + (classes.length ? ' class="' + classes.join(' ') + '"' : '') + '>' +
						($(that).is('.show-group-labels') && parent.is('optgroup') ? '<strong>' + parent.attr('label') + ':</strong> ' : '') +
						(option.is("[data-icon]") ?
								'<i class="' + option.attr('data-icon') + '"></i>&nbsp'
								: ''
						) +
						state.text + '</span>'
					);
				}
			},
			options
		);

		var emptyValueOption = $(this).find('option[value=""]');
		if (emptyValueOption.length) {
			options.placeholder = emptyValueOption.text();
			options.allowClear = true;
		}

		$(this).select2(options);

		this.updateRequiredState = function(triggerEvent) {
			if (typeof($(this).attr('required')) !== 'undefined' || $(this).prop('required') || $(this).is('[data-required]')) {
				if (typeof(triggerEvent) === 'undefined') {
					triggerEvent = true;
				}
				var advancedSelectElement = $(this).siblings('.select2').find('.select2-selection');
				var invalidValue = ['', '0'].includes($(this).val()) || advancedSelectElement.is('.select2-selection--multiple') && !$(this).val().length;
				if (triggerEvent) {
					var eventData = {
						invalidValue: invalidValue,
						advancedSelectElement: advancedSelectElement
					};
					const e = $.Event('lms:advanced_select_validate_required');
					$(this).trigger(e, eventData);
					if (typeof(e.result) === 'undefined' || e.result) {
						advancedSelectElement.toggleClass('lms-ui-error', invalidValue);
					}
				} else {
					advancedSelectElement.toggleClass('lms-ui-error', invalidValue);
				}
			}
		}

		this.updateRequiredState(false);

		$(this).on('change', function() {
			this.updateRequiredState();
		}).on("select2:clear", function(){
			$(this).on("select2:opening.cancelOpen", function(e){
				e.preventDefault();

				$(this).off("select2:opening.cancelOpen");
			});
		}).on('lms:advanced_select_update', function() {
			var invalidValue = ['', '0'].includes($(this).val());
			var advancedSelectElement = $(this).siblings('.select2').find('.select2-selection');
			advancedSelectElement.toggleClass('lms-ui-error', invalidValue);
			$(this).trigger(
				'lms:advanced_select_validate_required',
				[{
					invalidValue: invalidValue,
					advancedSelectElement: advancedSelectElement
				}]
			);
		});

		$(document).on('select2:open', function() {
			setTimeout(
				function() {
					$('.select2-container--open .select2-search__field').focus();
				},
				100
			);
		});
	});
}

function updateAdvancedSelectsTest(selector) {
	$(selector).each(function() {
		$(this).trigger('change.select2');
	});
}

function activateAdvancedSelectTest(selector) {
	$(selector).select2('focus');
}

function setAddressList(selector, address_list, preselection) {
	var icon;
	var select = $(selector);

	preselection = typeof(preselection) !== 'undefined' && preselection;

	var addresses = [];
	$.each(address_list, function (key, value) {
		addresses.push(value);
	});
	addresses.sort(function (a, b) {
		var a_city = a.location_city_name.toLowerCase();
		var b_city = b.location_city_name.toLowerCase();
		if (a_city > b_city) {
			return 1;
		} else if (a_city < b_city) {
			return -1;
		}
		var a_street = a.location_street_name;
		var b_street = b.location_street_name;
		if (a_street && !b_street) {
			return -1;
		} else if (b_street && !a_street) {
			return 1;
		} else if (!a_street && !b_street) {
			return 0;
		}
		a_street = a_street.toLowerCase();
		b_street = b_street.toLowerCase();
		if (a_street > b_street) {
			return 1;
		} else if (a_street < b_street) {
			return -1;
		}
		return 0;
	});
	var html = '<option value="0">—</option>';
	$.each(addresses, function () {
		switch (this.location_address_type) {
			case "0":
				icon = "lms-ui-icon-mail fa-fw";
				break; // postal address
			case "1":
				icon = "lms-ui-icon-home fa-fw";
				break; // billing address
			case "2":
				icon = "lms-ui-icon-customer-location fa-fw";
				break; // location/recipient address
			case "3":
				icon = "lms-ui-icon-default-customer-location fa-fw";
				break; // default location address
			case "4":
				icon = "lms-ui-icon-document fa-fw";
				break; // invoice address

			default:
				icon = "";
		}

		html += '<option value="' + this.address_id + '" data-icon="' + icon + '"' +
			' data-territ="' + this.teryt + '"' +
			(preselection && this.hasOwnProperty('default_address') ? ' selected' : '') + '>' +
			this.location + '</option>';
	});

	select.html(html);
	select.find('option[data-icon]').each(function() {
		$(this).html('<i class="' + $(this).attr('data-icon') + '"></i>&nbsp;' + $(this).html());
	});
	updateAdvancedSelectsTest(select);
}

function init_comboboxes(selector) {
	$(selector).each(function() {
		$(this).scombobox($.extend({ wrap: false },
			$(this).attr('data-options') ? JSON.parse($(this).attr('data-options')) : {},
			$(this).attr('data-alt-field') ? { altField: $(this).attr('data-alt-field') } : {},
			$(this).attr('data-alt-invalid-field') ? { altInvalidField: $(this).attr('data-alt-invalid-field') } : {}
		));

		var scombobox = $(this).parent('.scombobox');
		var scomboboxDisplay = $('.scombobox-display', scombobox);
		scomboboxDisplay.addClass(
			$.grep($('select', scombobox).attr('class').split(' '), function(value) {
				return value !== 'lms-ui-combobox';
			})
		).attr('placeholder', $t("Select/enter value"));

		if (typeof($(this).attr('data-value')) === 'string' &&
			$(this).attr('data-value').length) {
			scombobox.scombobox('val', $(this).attr('data-value'));
			$(this).removeAttr('data-value');
		} else if ($(this).attr('data-id-value')) {
			scombobox.scombobox('val', $(this).attr('data-id-value'));
		}
	});
	if ($('.scombobox').length) {
		// dynamicaly insert hidden input element with name as original select element
		// the purpose is simple: we want to submit custom value to server
		$('.scombobox').scombobox('change', function (e) {
			var scomboboxelem = $(this).closest('.scombobox');
			var name = scomboboxelem.find('select').attr('name');
			$(this).attr('name', name);
		}, 'lms-ui');
		// hide tooltip after combo box activation because it can interfere with dropdown list
		$('.scombobox').scombobox('click', function(e) {
			if ($(this).is('[data-tooltip]')) {
				$(this).removeAttr('data-tooltip')
				if ($(this).data('ui-tooltip')) {
					$(this).tooltip('disable');
				}
			}
		}, 'lms-ui');
		$('.scombobox').scombobox('keypress', function(e) {
			if ($(this).is('[data-tooltip]')) {
				$(this).removeAttr('data-tooltip');
				if ($(this).data('ui-tooltip')) {
					$(this).tooltip('disable');
				}
			}
		}, 'lms-ui');
	}
}

function updateComboBoxes(selector) {
	$(selector).each(function() {
		var value = $(this).scombobox('val');
		$(this).scombobox('fill');
		$(this).scombobox('val', value);
	});
}

function init_datatables(selector) {
	$(selector).each(function() {
		var elem = this;
		var init = {};

		init.displayStart = $(elem).attr('data-display-start');
		if (init.displayStart === undefined) {
			init.displayStart = 0;
		}
		init.searchColumns = $(elem).attr('data-search-columns');
		if (init.searchColumns === undefined) {
			init.searchColumns = [];
		} else {
			init.searchColumns = JSON.parse(init.searchColumns);
		}
		init.stateSave = $(elem).attr('data-state-save');
		init.stateSaveProps = true;
		if (init.stateSave === undefined) {
			init.stateSave = false;
		} else if (init.stateSave.match(/^\[(.+)\]$/)) {
			init.stateSaveProps = JSON.parse(RegExp.$1);
		} else {
			init.stateSave = true;
		}
		init.ordering = $(elem).attr('data-ordering');
		if (init.ordering === undefined) {
			init.ordering = true;
		}
		init.orderCellsTop = $(elem).attr('data-searching');
		if (init.orderCellsTop === undefined) {
			init.orderCellsTop = true;
		}
		init.dom = '<"top"<"lms-ui-datatable-toolbar"<"lms-ui-datatable-clear-settings"><"lms-ui-datatable-column-toggle">l>pf>rt<"bottom"i><"clear">';
		$(elem).data('init', init);

		var trStyle = $(elem).closest('tr').attr('style');
		if (trStyle !== undefined && trStyle.match(/display:\s*none/)) {
			return;
		}

		var columnSearch = $(elem).hasClass('lms-ui-datatable-column-search');
		var columnToggle = $(elem).hasClass('lms-ui-datatable-column-toggle');

		if (columnSearch) {
			var tr = $('thead tr', elem).clone().addClass('search-row');
			tr.appendTo($('thead', elem)).find('th').each(function (key, th) {
				var content = '';
				if ((searchable = $(th).attr('data-searchable')) === undefined ||
					searchable == 'true') {
					if ((selectValue = $(th).attr('data-select-value')) !== undefined &&
						selectValue == 'true') {
						var selectValues = [];
						tr.parent().siblings('tbody').children('tr').each(function (index, row) {
							var value = $($('td', row)[key]).attr('data-search');
							if (value === undefined) {
								value = $($('td', row)[key]).html().trim();
							}
							if (!value.length || selectValues.indexOf(value) > -1)
								return;
							selectValues.push(value);
						});
						if (selectValues.length > 1) {
							content = '<select' + ($(th).attr('data-filter-id') ? ' id="' + $(th).attr('data-filter-id') + '"' : '') +
								'><option value="">' + $t('— any —') + '</option>';
							selectValues.sort().forEach(function (value, index) {
								content += '<option value="' + value + '">' + value + '</option>';
							});
							content += '</select>';
						}
					} else {
						content = '<input type="search" placeholder="' + $t('Search') + '"' +
							($(th).attr('data-filter-id') ? ' id="' + $(th).attr('data-filter-id') + '"' : '') + '>';
					}
				} else {
					content = '';
				}
				$(th).html(content);
			});
			$('thead .search-row input', elem).on('keyup change search', function () {
				$(elem).DataTable().column($(this).parent().index() + ':visible')
					.search(this.value.length ? this.value : '', true).draw();
			});
			$('thead .search-row select', elem).on('change', function () {
				var value = this.value.replace(/([()])/g, '\\$1');
				$(elem).DataTable().column($(this).parent().index() + ':visible')
					.search(value.length ? '^' + value + '$' : '', true).draw();
			});
		}

		$(elem).on('init.dt', function (e, settings) {
			var searchColumns = $(this).data('init').searchColumns;
			var api = new $.fn.dataTable.Api(settings);
			$(this).data('api', api);
			var state = api.state.loaded();

			if (state && columnSearch) {
				var i = 0;
				var searchFields = $('thead input[type="search"],thead select', elem);
				api.columns().every(function (index) {
					var columnState = state.columns[index];
					var searchValue = '';
					if (!columnState.visible) {
						return;
					}
					if (typeof searchColumns[index].search === 'undefined') {
						$(searchFields[i]).val(state.columns[index].search.search.replace(/[\^\$\\]/g, ''));
					} else {
						$(searchFields[i]).val(searchColumns[index].search.replace(/[\^\$\\]/g, ''));
						if (searchColumns[index].search.length) {
							if ($(searchFields[i]).is('thead select')) {
								searchValue = '^' + searchColumns[index].search + '$';
							} else {
								searchValue = searchColumns[index].search;
							}
						}
						api.column(index).search(searchValue, true).draw();
					}
					i++;
				});
			}

			if (columnToggle) {
				var toggle = $(elem).siblings('div.top').find('div.lms-ui-datatable-column-toggle');
				var content = '<form name="' + $(elem).attr('id') + '" class="column-toggle">' +
					'<select class="column-toggle" class="lms-ui-multiselect" name="' +
					$(elem).attr('id') + '-column-toggle[]" multiple' +
					' title="' + $t('Column visibility') + '">';
				api.columns().every(function (index) {
					var text = $(this.header()).text().trim();
					if (text.indexOf(':') > 0) {
						content += '<option value="' + index + '"' +
							(!state || state.columns[index].visible ? ' selected' : '') + '>' + text.replace(':', '') + '</option>';
					}
				});
				content += '</select></form>';
				toggle.html(content);
				var multiselectId = toggle.find('select.column-toggle').uniqueId().attr('id');
				new multiselect({
					id: multiselectId,
					defaultValue: null,
					icon: 'lms-ui-icon-configuration',
					type: 'tiny'
				});
				toggle.find('#' + multiselectId).on('lms:multiselect:itemclick', function (e, data) {
					api.column(data.index).visible(data.checked);
				});
			}

			var clearSettings = $(elem).siblings('div.top').find('div.lms-ui-datatable-clear-settings');
			clearSettings.html('<i class="lms-ui-icon-clear" title="' + $t('Clear settings') + '"/>');
			clearSettings.click(function () {
				if (state) {
					api.state.clear();
				}
				api.columns().every(function () {
					this.visible(true);
				});
				$('thead tr:last-child th', elem).each(function (index, th) {
					if ($('input[type="search"]', th).length) {
						$('input[type="search"]', th).val('');
						api.column(index).search('');
					} else if ($('select', th).length) {
						$('select', th).prop('selectedIndex', 0);
						api.column(index).search('');
					}
				});
				$(elem).parent().find('.column-toggle').each(function () {
					$(this).find('option:not(:disabled)').attr('selected', 'selected');
				}).trigger('lms:multiselect:updated');

				var pageLen = $(elem).attr('data-page-length');
				if (pageLen !== undefined) {
					api.page.len(pageLen);
				} else {
					api.page.len(10);
				}

				var order = $(elem).attr('data-order');
				if (order !== undefined) {
					api.order(JSON.parse(order));
				} else {
					api.order([[0, 'asc']]);
				}
				api.search('');

				api.draw('full-hold');

				var displayStart = $(elem).attr('data-display-start');
				api.page(displayStart !== undefined ?
					Math.ceil(displayStart / pageLen) : 0).draw('page');
			});

			if (elementsToInitiate > 0) {
				elementsToInitiate--;
				if (!elementsToInitiate) {
					show_pagecontent();
				}
			}
		}).on('column-visibility.dt', function (e, settings, column, visible) {
			if (!visible)
				return;
			var api = $(this).data('api');
			var searchValue = api.columns(column).search()[0];
			var state = api.state();
			var columnStates = state ? state.columns : null;
			var i = 0;
			api.columns().every(function (index) {
				if (index == column) {
					$('thead tr:last-child th:nth-child(' + (i + 1) + ') :input', elem).val(searchValue.replace(/[\^\$\\]/g, ''));
				}
				if (columnStates && !columnStates[index].visible) {
					return;
				}
				i++;
			});
		}).on('responsive-resize.dt', function (e, datatable, columns) {
			// first fired events contains "-" characters instead of column visibility states
			// so we should omit this event
			if (typeof (columns[columns.length - 1]) == 'boolean') {
				var search_fields = $(this).closest('table').find('.search-row th');
				$.each(columns, function (index, visible) {
					datatable.column(index).visible(true);
					if (visible) {
						search_fields.eq(index).show();
					} else {
						search_fields.eq(index).hide();
					}
				});
			}
		}).on('mouseenter', '.child', function () {
			$(this).prev().addClass('highlight');
		}).on('mouseleave', '.child', function () {
			$(this).prev().removeClass('highlight');
		});

		$(elem).DataTable({
//			language: {
//				url: "js/jquery-datatables-i18n/" + lmsSettings.language + ".json"
//			},
			responsive: {
				details: {
					display: $.fn.dataTable.Responsive.display.childRowImmediate,
					type: ''
				}
			},
			language: $.extend(dataTablesLanguage, {
				"emptyTable": $(elem).attr('data-empty-table-message')
			}),
			initComplete: function (settings, json) {
				$(elem).show();
			},
			dom: init.dom,
			stripeClasses: [],
			//deferRender: true,
			processing: true,
			stateDuration: lmsSettings.settingsTimeout,
			lengthMenu: [[10, 25, 50, 100, -1], [10, 25, 50, 100, $t('all')]],
			displayStart: init.displayStart,
			searchCols: init.searchColumns,
			stateSave: init.stateSave,
			stateSaveProps: init.stateSaveProps,
			ordering: init.ordering,
			orderCellsTop: init.orderCellsTop,
			stateSaveParams: function (settings, data) {
				var api = new $.fn.dataTable.Api(settings);
				var stateSaveProps = api.init().stateSaveProps;
				if (!Array.isArray(stateSaveProps)) {
					return;
				}
				for (var property in data) {
					if (data.hasOwnProperty(property)) {
						if (property == "time" || stateSaveProps.indexOf(property) >= 0) {
							continue;
						}
						delete data[property];
					}
				}
			}
		});
	});
}

function init_titlebars(selector) {
	$(selector).each(function() {
		$(this).prop('onclick', null);
		$(this).click(function () {
			var elemid = $(this).attr('data-lmsbox-content');
			$('#' + elemid).toggle();
			setStorageItem(elemid, $('#' + elemid).is(':visible') ? '1' : '0', 'local');
			$('#' + elemid).find('.lms-ui-datatable').each(function () {
				if (!$.fn.dataTable.isDataTable(this)) {
					init_datatables(this);
				}
			});
		});
		$(this).find('td a,td :input, div a,div :input').click(function (e) {
			e.stopPropagation();
		});
	});
}

function init_attachment_lists(selector) {
	if (!selector) {
		selector = 'body';
	}

	$(selector + ' .toggle-file-list').click(function() {
		var containerid = parseInt($(this).attr('data-container-id'));
		var elem = $('#files-' + containerid);
		elem.toggle();
		$(this).html('<img src="img/' + (elem.is(':visible')  ? 'desc' : 'asc') + '_order.gif">');
	});

	$(selector + ' .container-edit').click(function() {
		var row = $(this).closest('.lms-ui-tab-table-row');
		row.find('.container-view,.container-edit').hide();
		row.find('.container-modify,.container-save,.container-cancel').show();
		var description = row.find('.container-modify > input');
		description.attr('data-old-value', description.val()).removeClass('alert').focus();
	});

	$(selector + ' .container-modify').keydown(function(e) {
		switch (e.key) {
			case 'Enter':
				$(this).closest('.lms-ui-tab-table-row').find('.container-save').click();
				break;
			case 'Escape':
				$(this).closest('.lms-ui-tab-table-row').find('.container-cancel').click();
				break;
		}
	});

	$(selector + ' .container-cancel').click(function() {
		var row = $(this).closest('.lms-ui-tab-table-row');
		row.find('.container-view,.container-edit').show();
		row.find('.container-modify,.container-save,.container-cancel').hide();
		var description = row.find('.container-modify > input');
		description.val(description.attr('data-old-value'));
	});

	$(selector + ' .container-save').click(function() {
		var row = $(this).closest('.lms-ui-tab-table-row');
		var description = row.find('.container-modify > input');
		if (description.attr('data-old-value') != description.val()) {
			var form = $('#filecontainer-form-' + row.attr('data-attachmenttype'));
			$.ajax({
				url: form.attr('action') + '&id=' + row.attr('data-id'),
				type: form.attr('method'),
				data: {
					description: description.val()
				},
				success: function (data) {
					if (data.hasOwnProperty('error')) {
						description.addClass('alert').attr('title', data.error);
					} else {
						row.find('.container-view,.container-edit').show();
						row.find('.container-modify,.container-save,.container-cancel').hide();
						row.find('.container-view').html(
							description.val().length ? Autolinker.link(description.val(), { stripPrefix: false }) : '---'
						);
					}
				}
			});
		}
	});

	$(selector + ' .container-del').click(function() {
		confirmDialog($t("Are you sure you want to delete this file container?"), this).done(function() {
			location.href = $(this).attr('href');
		});
		return false;
	});

	$(selector + ' .container-file-del').click(function() {
		var filename = escapeHtml($(this).attr('data-filename')).replace(/\$/g, '&#36;');
		var message = $(this.form).find('.container-file-del').length === 1 ?
			$t("Delete the last file '$a' and its container?", filename)
			: $t("Delete file '$a' from this container?", filename);
		confirmDialog(message, this).done(function() {
			this.form.elements.fileid.value = this.value;
			this.form.submit();
		});
		return false;
	});

	$(selector + ' .container-add-button').click(function() {
		var addbutton = $(this);
		addbutton.closest('.lms-ui-tab-buttons').prop('disabled', true);
		var formdata = new FormData(this.form);
		formdata.delete(addbutton.parent().find('[type="file"]').attr('name'));
		$.ajax($(this.form).attr('action'), {
			type: "POST",
			contentType: false,
			dataType: "json",
			data: formdata,
			processData: false,
			success: function(data) {
				if (data.hasOwnProperty("url")) {
					location.href = data.url;
				}
				addbutton.closest('.lms-ui-tab-buttons').prop('disabled', false);
			},
			error: function() {
				addbutton.closest('.lms-ui-tab-buttons').prop('disabled', false);
			}
		});
		return false;
	});
}

function initAutoGrow(selector) {
	$(selector).filter(':not(.lms-ui-autogrow-initiated)').each(function() {
		if ($(this).is('textarea')) {
			if ($(this).is(':visible')) {
				$(this).autoHeight();
			}
		} else {
			$(this).inputAutogrow({
				minWidth: 150,
				maxWidth: 500
			}).addClass('lms-ui-autogrow-initiated');
		}
	});
}

function initAutoComplete(selector) {
	if ($('body.lms-ui-mobile').length) {
		return;
	}

	$(selector).each(function() {
		var elem = $(this);
		var storageItemName = 'autocomplete[form="' + $(this.form).attr('name') + '"][name="' + elem.attr('name') + '"]';
		var textAreaNameValues = getStorageItem(storageItemName, 'local');
		if (textAreaNameValues == null) {
			textAreaNameValues = [];
		} else {
			textAreaNameValues = JSON.parse(textAreaNameValues);
		}
		elem.autocomplete({
			minLength: 0,
			source: textAreaNameValues,
			select: function() {
				var that = $(this);
				if (that.is('.lms-ui-autogrow')) {
					setTimeout(
						function() {
							that.trigger('lms:textarea:changed');
						},
						1
					)
				}
			}
		}).click(function() {
			$(this).autocomplete('search', '');
		});

		$(this.form).on('submit', function() {
			var textAreaNameValues = getStorageItem(storageItemName, 'local');
			if (textAreaNameValues == null) {
				textAreaNameValues = [];
			} else {
				textAreaNameValues = JSON.parse(textAreaNameValues);
			}
			var value = elem.val();
			if (textAreaNameValues.indexOf(value) === -1) {
				textAreaNameValues.push(value);
				textAreaNameValues.sort();
				setStorageItem(storageItemName, JSON.stringify(textAreaNameValues), 'local');
			}
		})
	});
}

function initListQuickSearch(options) {
	$.extend({
		single: false,
		field_name_pattern: 'list',
		item_content: function(item) {
			if (item.hasOwnProperty('name')) {
				return sprintf('(#%06d)', item.id) + ' <a class="lms-ui-list-item-name" href="?m=list&id=' + item.id + '">' + item.name + '</a>';
			} else {
				return '<a class="lms-ui-list-item-name" href="?m=list&id=' + item.id + '">' + sprintf('#%06d', item.id) + '</a>';
			}
		},
		excluded_elements: [],
		conflict_lists: []
	}, options);
	if (!options.hasOwnProperty('selector') || !options.hasOwnProperty('ajax')) {
		return;
	}
	var list_container = $(options.selector);
	if (!list_container.length) {
		return;
	}
	var list = list_container.find('.lms-ui-list');
	var list_suggestion = list_container.find('.lms-ui-list-suggestion');
	var form = list_container.closest('form');
	new AutoSuggest({
		form: form[0],
		elem: list_suggestion[0],
		uri: options.ajax,
		suggestionContainer: '#lms-ui-list-suggestion-container',
		autoSubmitForm: false,
		onSubmit: function (data) {
			list_suggestion.val('');
			var html = '<li data-item-id="' + data.id + '">' +
				'<input type="hidden" name="' + options.field_name_pattern.replace('%id%', data.id) + '" value="' + data.id + '">' +
				'<i class="lms-ui-icon-delete lms-ui-list-unlink"></i>' + (options.item_content)(data) + '</li>';
			if (options.single) {
				list.html(html).show();
			} else {
				list.append(html).show();
			}
			list_container.trigger('lms:list_updated', {list: list.find('li')});
			form.trigger('lms:form_validation_failed');
		},
		onLoad: function (suggestions) {
			var result = [];
			var itemids = [];

			list.find('li[data-item-id]').each(function () {
				itemids.push($(this).attr('data-item-id'));
			});
			$(options.conflict_lists).each(function (key, list) {
				$(list).find('li[data-item-id]').each(function () {
					itemids.push($(this).attr('data-item-id'));
				});
			});

			itemids = itemids.concat(options.excluded_elements);

			$.each(suggestions, function (key, suggestion) {
				if (itemids.indexOf(suggestion.id) == -1) {
					result.push(suggestion);
				}
			});

			return result;
		}
	});
}

function initMultiChecks(selector) {
	var tbodies = $(selector);
	$.each(tbodies, function(index, elem) {
		var tbody = $(elem);
		if (tbody.is('table')) {
			tbody = tbody.find('tbody');
		}

		if (tbody.is('[data-multi-check-init]')) {
			return;
		}
		tbody.attr('data-multi-check-init', 1);

		var checkHidden = tbody.is('.lms-ui-multi-check-hidden');
		var checkboxes = tbody.parent().find('[type="checkbox"]');
		var allcheckboxes = checkboxes.filter('.lms-ui-multi-check');

		function getSelectableCheckboxes() {
			return checkHidden ? allcheckboxes : allcheckboxes.filter(':visible');
		}

		var checkall = checkboxes.filter('.lms-ui-multi-check-all');
		if (!checkall.length) {
			checkall = tbody.siblings('thead,tfoot').filter('.lms-ui-multi-check-all');
		}
		if (checkall.length) {
			checkall.parent().addClass('lms-ui-multi-check-all');
			checkall.click(function() {
				var selectable = getSelectableCheckboxes();
				var checked = selectable.length > 0 && this.checked;
				checkall.prop('checked', checked);
				selectable.prop('checked', checked);
			});
		} else {
			checkall = null;
		}

		// Reconcile filtered rows and report whether a bulk action has any selected items.
		elem.updateCheckAll = function() {
			if (!checkHidden) {
				allcheckboxes.filter(':checked,[data-prev-checked]').filter(':hidden')
					.prop('checked', false).removeAttr('data-prev-checked');
			}
			updateCheckAll();
			return allcheckboxes.is(':checked:enabled');
		};

		function checkElements(checkbox) {
			// reorder all checkboxes list when it is contained in lms-ui-datatable
			if ($(checkbox).closest('.lms-ui-datatable').length) {
				checkboxes = tbody.parent().find('[type="checkbox"]');
				allcheckboxes = checkboxes.filter('.lms-ui-multi-check');
			}

			var selectable = getSelectableCheckboxes();
			var i = selectable.index(selectable.filter('[data-prev-checked]:visible')),
				j = selectable.index(checkbox);
			if (i > -1 && j > -1) {
				var checked = selectable.eq(i).attr('data-prev-checked') === 'true';
				var start = Math.min(i, j);
				var stop = Math.max(i, j);
				for (i = start; i <= stop; i++) {
					selectable[i].checked = checked;
					if (i > start && i < stop) {
						selectable.eq(i).trigger('change');
					}
				}
			}
			updateCheckAll();
		}

		function updateCheckAll() {
			if (checkall) {
				var selectable = getSelectableCheckboxes();
				checkall.prop('checked', selectable.length > 0 && selectable.filter(':checked').length === selectable.length);
			}
		}

		function initCheck(elem) {
			var checkbox = $(elem)[0];
			var row = $(checkbox).closest('tr,.lms-ui-tab-table-row');

			if (row.is('[data-multi-check-init]')) {
				return;
			}
			row.attr('data-multi-check-init', 1);

			row.click(function(e) {
				if ($(e.target).closest('.lms-ui-button-clipboard').length ||
					$(e.target).closest('.lms-ui-multi-check-ignore').length) {
					return;
				}
				if (e.shiftKey) {
					checkElements(checkbox);
				} else {
					checkbox.checked = !checkbox.checked;
					allcheckboxes.filter('[data-prev-checked]').removeAttr('data-prev-checked');
					$(checkbox).attr('data-prev-checked', checkbox.checked);
					updateCheckAll();
				}
				$(this).find('[type="checkbox"]').triggerHandler('change');
			});
			row.find('[type="checkbox"]').click(function(e) {
				if (e.shiftKey) {
					checkElements(this);
				} else {
					allcheckboxes.filter('[data-prev-checked]').removeAttr('data-prev-checked');
					$(this).attr('data-prev-checked', this.checked);
					updateCheckAll();
				}
				e.stopPropagation();
			});
			row.find('a:not(.lms-ui-button-clipboard,.lms-ui-button)').click(function(e) {
				e.stopPropagation();
			});
		}

		function initAllChecks() {
			$.each(allcheckboxes, function(index, elem) {
				initCheck(elem);
			});
		}
		initAllChecks();

		tbody.on('lms:update_check_all', function() {
			elem.updateCheckAll();
		}).on('lms:refresh_multi_check', function() {
			checkboxes = tbody.parent().find('[type="checkbox"]');
			allcheckboxes = checkboxes.filter('.lms-ui-multi-check');
			initAllChecks();
		});
	});
}

function initRolloverHints(selectors) {
	if (!Array.isArray(selectors)) {
		selectors = [ selectors ];
	}

	$.each(selectors, function(idx, selector) {
		$(selector).each(function() {
			var elem = $(this);
			if (!elem.is('[data-init]')) {
				var content = elem.attr('data-hint');
				var url = elem.attr('data-url');

				elem.attr('data-init', '1').removeAttr('data-hint');

				if (url) {
					content = function (callback) {
						$.ajax(url, {
							async: true,
							success: function(data) {
								callback('<div class="lms-ui-hint-titlebar">' +
									'<div class="lms-ui-hint-title"></div>' +
									'<i class="lms-ui-icon-hide close-button"></i>' +
									'</div>' +
									'<div class="lms-ui-hint-content">' +
									data +
									'</div>'
								);
								elem.trigger('lms:hint:ready');
							}
						});
					}
				} else {
					content = '<div class="lms-ui-hint-titlebar">' +
						'<div class="lms-ui-hint-title"></div>' +
						'<i class="lms-ui-icon-hide close-button"></i>' +
						'</div>' +
						'<div class="lms-ui-hint-content">' +
						content +
						'</div>';
				}

				var tooltipClass = elem.attr('data-tooltip-class');

				elem.tooltip({
					items: elem,
					show: false,
					//hide: false,
					track: false,
					position: {my: "left top", at: "left bottom", collision: "flipfit"},
					open: function (e, ui) {
						$(ui.tooltip).find('.close-button').click(function () {
							elem.tooltip('close').removeClass('open');
							if ($('body.lms-ui-mobile').length) {
								disableFullScreenPopup();
							}
							$(ui.tooltip).remove();
						});

						elem.addClass('open');

						if ($('body.lms-ui-mobile').length) {
							enableFullScreenPopup();
						}

						if (typeof(content) !== 'function') {
							elem.trigger('lms:hint:ready');
						}

						if (typeof (e.originalEvent) === 'undefined') {
							return false;
						}

						var id = $(ui.tooltip).attr('id');
						$('div.ui-tooltip').not('#' + id).remove();
					},
					close: function (e, ui) {
						$(ui.tooltip).mouseenter(function () {
							$(this).stop(true);
						}).mouseleave(function () {
							elem.tooltip('close').toggleClass('open');
							if ($('body.lms-ui-mobile').length) {
								disableFullScreenPopup();
							}
							$(this).remove();
						});
					},
					create: function() {
						elem.tooltip('open');
					},
					classes: {
						'ui-tooltip': 'lms-ui-hint-rollover' + (tooltipClass ? ' ' + tooltipClass : '')
					},
					content: content
				});
			}
		});
	});
}

function initToggleHints(selectors) {
	if (!Array.isArray(selectors)) {
		selectors = [ selectors ];
	}

	$.each(selectors, function(idx, selector) {
		$(selector).each(function() {
			var elem = $(this);
			if (!elem.is('[data-init]')) {
				var content = elem.attr('data-hint');
				var url = elem.attr('data-url');

				elem.attr('data-init', '1').removeAttr('data-hint');

				elem.on('mouseenter mouseover mouseleave', function(e) {
					e.stopImmediatePropagation();
				}).click(function() {
					if (!elem.is('[data-init="2"]')) {
						elem.attr('data-init', '2');

						if (url) {
							content = function (callback) {
								$.ajax(url, {
									async: true,
									success: function(data) {
										callback('<div class="lms-ui-hint-titlebar">' +
											'<div class="lms-ui-hint-title"></div>' +
											'<i class="lms-ui-icon-hide close-button"></i>' +
											'</div>' +
											'<div class="lms-ui-hint-content">' +
											data +
											'</div>'
										)
										elem.trigger('lms:hint:ready');
										//elem.tooltip('open');
									}
								});
							}
						} else {
							content = '<div class="lms-ui-hint-titlebar">' +
								'<div class="lms-ui-hint-title"></div>' +
								'<i class="lms-ui-icon-hide close-button"></i>' +
								'</div>' +
								'<div class="lms-ui-hint-content">' +
								content +
								'</div>';
						}

						var tooltipClass = elem.attr('data-tooltip-class');

						elem.tooltip({
							items: elem,
							show: false,
							hide: false,
							track: false,
							position: {my: "left top", at: "left bottom", collision: "flipfit"},
							open: function (e, ui) {
								$(ui.tooltip).find('.close-button').click(function () {
									elem.tooltip('close').toggleClass('open');
									if ($('body.lms-ui-mobile').length) {
										disableFullScreenPopup();
									}
								});

								if (typeof(content) !== 'function') {
									elem.trigger('lms:hint:ready');
								}

								if (typeof (e.originalEvent) === 'undefined') {
									return false;
								}

								var id = $(ui.tooltip).attr('id');
								$('div.ui-tooltip').not('#' + id).remove();
							},
							close: function (e, ui) {
								$(ui.tooltip).mouseenter(function () {
									$(this).stop(true);
								}).mouseleave(function () {
									$(this).remove();
								});
							},
							classes: {
								'ui-tooltip': 'lms-ui-hint-toggle' + (tooltipClass ? ' ' + tooltipClass : '')
							},
							content: content
						});
					}
					if (elem.is('.open')) {
						if ($('body.lms-ui-mobile').length) {
							disableFullScreenPopup();
						}
						elem.tooltip('close').toggleClass('open');
					} else {
						if ($('body.lms-ui-mobile').length) {
							enableFullScreenPopup();
						}
						elem.tooltip('open').toggleClass('open');
					}
				});
			}
		});
	});
}

function showGallery(data) {
	$('.lms-ui-gallery-container').show();
	Galleria.ready(function() {
		var gallery = this;
		this.addElement('buttons').appendChild('container', 'buttons');
		this.$('buttons').html('<i class="fullscreen-button lms-ui-icon-fullscreen-on"></i><i class="close-button lms-ui-icon-hide"></i>')
			.on('click', 'i', function() {
				if ($(this).is('.close-button')) {
					gallery.destroy();
					$('.lms-ui-gallery-container').hide();
				} else {
					gallery.toggleFullscreen();
					$(this).toggleClass(['lms-ui-icon-fullscreen-on', 'lms-ui-icon-fullscreen-off']);
				}
			});
		this.attachKeyboard({
			left: this.prev, // applies the native prev() function
			right: this.next,
			escape: function() {
				gallery.destroy();
				$('.lms-ui-gallery-container').hide();
			}
		});
		this.lazyLoadChunks(10);
	}).run(".lms-ui-gallery", {
		dataSource: data,
		keepSource: true,
		thumbnails: "lazy",
		preload: 0,
		_toggleInfo: false
	});
}

function enableFullScreenPopup() {
	$('html,body').addClass('fullscreen-popup');
}

function disableFullScreenPopup() {
	if (!$('.lms-ui-popup.fullscreen-popup:visible').length) {
		$('html,body').removeClass('fullscreen-popup');
	}
}

function initDocumentViewers(selectors) {
	var previewContentTypes = {
		'image/jpeg': 'image',
		'image/png': 'image',
		'image/gif': 'image',
		'audio/mp3': 'audio',
		'audio/mpeg': 'audio',
		'audio/ogg': 'audio',
		'audio/oga': 'audio',
		'audio/wav': 'audio',
		'audio/x-wav': 'audio',
		'video/mp4': 'video',
		'video/ogg': 'video',
		'video/webm': 'video',
		'application/pdf': 'pdf',
	};

	if (!Array.isArray(selectors)) {
		selectors = [ selectors ];
	}

	$.each(selectors, function(idx, selector) {
		var documentViewers = $(selector);

		documentViewers.find('.preview').closest('[data-type]:not([data-preview-type])').each(function() {
			var contentType = $(this).attr('data-type');
			var previewType = previewContentTypes.hasOwnProperty(contentType) ? previewContentTypes[contentType] : '';
			var officeDocument = false;

			if (!previewType.length) {
				officeDocument = contentType.match(/^application\/(rtf|msword|ms-excel|.+(oasis|opendocument|openxml).+)$/i) ? true : false;
				if (lmsSettings.office2pdfCommand.length && officeDocument && !$(this).is('[data-office2pdf="0"]')) {
					previewType = 'office';
				}
			}

			if (previewType.length) {
				$(this).attr('data-preview-type', previewType);
			}

			if (contentType.match(/pdf/i)) {
				$(this).find('i').addClass('pdf');
			} else if (officeDocument) {
				if (contentType.match(/(text|rtf|msword|openxmlformats.+document)/i)) {
					$(this).find('i').addClass('doc');
				} else if (contentType.match(/(spreadsheet|ms-excel|openxmlformats.+sheet)/i)) {
					$(this).find('i').addClass('xls');
				}
			}

			if (previewType == 'office') {
				$(this).parent().append('<a class="lms-ui-button download"><i class="lms-ui-icon-download"></i></a>');
			}
		});

		documentViewers.find('[data-preview-type]').tooltip({
			track: true,
			items: '[data-preview-type="image"]',
			show: false,
			//hide: false,
			classes: {
				'ui-tooltip': 'documentview'
			},
			content: function () {
				var href = $(this).attr('href') + '&api=1&thumbnail=300';
				return '<img src="' + href + '" style="max-width: 300px;">';
				//return '';
			}
		});

		documentViewers.find('[data-preview-type]').on("click", function () {
			var dialog = $('#' + $(this).attr('data-dialog-id'));
			var url = dialog.attr('data-url');
			if ($(this).is('[data-preview-type="image"]')) {
				$(this).tooltip('disable');
				dialog.html('<img src="' + url + '" style="width: 100%;">');
			} else if ($(this).is('[data-preview-type="audio"]')) {
				dialog.html('<audio src="' + url + '" style="width: 100%;" controls preload="none">' +
					$t('Your browser does not support the audio element.') + '</audio>');
				var audioelem = dialog.find('audio').get(0);
				audioelem.currentTime = 0;
				audioelem.play();
			} else if ($(this).is('[data-preview-type="video"]')) {
				dialog.html('<video src="' + url + '" style="width: 100%;" controls preload="none">' +
					$t('Your browser does not support the video element.') + '</video>');
				var videoelem = dialog.find('video').get(0);
				videoelem.currentTime = 0;
				videoelem.play();
			} else if ($(this).is('[data-preview-type="pdf"],[data-preview-type="office"]')) {
				window.open(
					url + '&preview-type=' + $(this).attr('data-preview-type'),
					'_blank',
					'left=' + (window.screen.availWidth * 0.1) +
					',top=' + (window.screen.availHeight * 0.1) +
					',width=' + (window.screen.availWidth * 0.8) +
					',height=' + (window.screen.availHeight * 0.8)
				);
				return false;
			}
			dialog.dialog('open');
			return false;
		});

		documentViewers.find('.documentviewdialog').dialog({
			modal: true,
			autoOpen: false,
			resizable: false,
			draggable: false,
			minWidth: 0,
			minHeight: 0,
			dialogClass: 'documentviewdialog',
			open: function (event, ui) {
				var elem = $('#' + $(this).attr('id').replace(/dialog/, ''));
				$(this).dialog('option', 'position', elem.is('.documentview[data-preview-type="audio"]') ?
					{my: 'center', at: 'center', of: window} : {my: 'top', at: 'top', of: window})
					.dialog('option', {width: 'auto'});
				$('.ui-widget-overlay').bind('click', function () {
					$(this).siblings('.ui-dialog').find('.ui-dialog-content')
						.dialog('close');
				});
			},
			close: function (event, ui) {
				var elem = $('#' + $(this).attr('id').replace(/dialog/, ''));
				if (elem.is('.documentview[data-preview-type="image"]')) {
					elem.tooltip('enable');
				} else if (elem.is('.documentview[data-preview-type="audio"]')) {
					$(this).find('audio').get(0).pause();
				} else if (elem.is('.documentview[data-preview-type="video"]')) {
					$(this).find('video').get(0).pause();
				}
			}
		})
			//		.on('click', function() {
			//			$(this).dialog('close');
			//		})
			.parent().resizable({
			aspectRatio: true
		}).draggable();

		documentViewers.find('.download').click(function() {
			var url = $(this).siblings('[data-preview-type]').attr('href');
			location.href = url + '&save=1';
		});
	});
}

function customerLocations(row) {
	return [row.dataset.location, row.dataset.location2].filter(Boolean);
}

function matchesCustomerLocation(row, selected) {
	var locations = customerLocations(row);
	return !selected || (selected === 'none' ? !locations.length : locations.some(location => selected === 'location:' + location));
}

$(function() {
	var autocomplete = "off";
	var scrollTimeout = null;

	$('#lms-ui-module-view').scroll(function(e) {
		if (scrollTimeout) {
			clearTimeout(scrollTimeout);
		}
		scrollTimeout = setTimeout(function() {
				history.replaceState({ scrollTop: $('#lms-ui-module-view').scrollTop()}, window.title );
			}, 200);
	});

	$('.lms-ui-button-submit').one('click', function(e) {
		$(this).unbind('click');
	});

	$('a.lms-ui-button').click(function(e) {
		if ($(this).is('[disabled]')) {
			e.stopImmediatePropagation();
			e.preventDefault();
		}
	});

	init_datepickers('div.calendar input,div.lms-ui-date,input.calendar,input.lms-ui-date');

	$('.lms-ui-button-date-period').click(function() {
		var from = $(this).attr('data-from');
		var to = $(this).attr('data-to');
		var period = $(this).attr('data-period');
		var fromdate, todate;
		var fromvalue = $(from).val();
		var tovalue = $(from).val();
		var time = $(this).is('.time');

		if (time) {
			if (fromvalue.match(/^[0-9]{4}\/[0-9]{2}\/[0-9]{2} [0-9]{2}:[0-9]{2}$/)) {
				fromdate = new Date(fromvalue.replace(/\//g, '-'));
			} else {
				fromdate = new Date();
			}
		} else {
			if (fromvalue.match(/^[0-9]{4}\/[0-9]{2}\/[0-9]{2}$/)) {
				fromdate = new Date(fromvalue.replace(/\//g, '-'));
			} else {
				fromdate = new Date();
			}
		}

		if (time) {
			if (tovalue.match(/^[0-9]{4}\/[0-9]{2}\/[0-9]{2} [0-9]{2}:[0-9]{2}$/)) {
				todate = new Date(tovalue.replace(/\//g, '-'));
			} else {
				todate = new Date();
			}
		} else {
			if (tovalue.match(/^[0-9]{4}\/[0-9]{2}\/[0-9]{2}$/)) {
				todate = new Date(tovalue.replace(/\//g, '-'));
			} else {
				todate = new Date();
			}
		}

		if (period === 'previous-month' || typeof(period) === 'undefined') {
			fromdate.setDate(0);
			fromdate.setDate(1);
			todate.setDate(0);
		} else if (period === 'current-month') {
			fromdate = new Date();
			todate = new Date();
			fromdate.setDate(1);
			todate = new Date(todate.getFullYear(), todate.getMonth() + 1, 0);
		} else if (period === 'next-month') {
			fromdate.setMonth(fromdate.getMonth() + 1);
			fromdate.setDate(1);
			if (todate.getMonth() == 11) {
				todate.setFullYear(todate.getFullYear() + 1);
			}
			todate.setMonth(fromdate.getMonth() + 1);
			todate.setDate(0);
		} else if (period === 'current-year') {
			fromdate.setMonth(0);
			fromdate.setDate(1);
			todate.setMonth(11);
			todate.setDate(31);
		} else if (period === 'previous-year' || period === 'next-year') {
			fromdate.setMonth(0);
			fromdate.setDate(1);
			if (period === 'previous-year') {
				fromdate.setFullYear(fromdate.getFullYear() - 1);
			} else {
				fromdate.setFullYear(fromdate.getFullYear() + 1);
			}
			todate.setMonth(11);
			todate.setDate(31);
			todate.setFullYear(fromdate.getFullYear());
		}

		if (time) {
			$(from).val(sprintf("%04d/%02d/%02d %02d:%02d", fromdate.getFullYear(), fromdate.getMonth() + 1, fromdate.getDate(), 0, 0));
			$(to).val(sprintf("%04d/%02d/%02d %02d:%02d", todate.getFullYear(), todate.getMonth() + 1, todate.getDate(), 23, 59));
		} else {
			$(from).datepicker("setDate", new Date(fromdate.getFullYear(), fromdate.getMonth(), fromdate.getDate()));
			$(to).datepicker("setDate", new Date(todate.getFullYear(), todate.getMonth(), todate.getDate()));
		}

		$(from).trigger('change');
	});

	$.datetimepicker.setLocale(lmsSettings.language);
	var datetimepickeroptions = {
		step: 30,
		closeOnDateSelect: true,
		dayOfWeekStart: 1,
		onShow: function (current_time, input) {
			if ($(input).is('[data-tooltip]') && $(input).data('ui-tooltip')) {
				$(input).tooltip('disable');
			}
			var icon = $(input).next();
			if (icon.is('[data-tooltip]') && icon.data('ui-tooltip')) {
				icon.tooltip('disable');
			}
		},
		onClose: function (current_time, input) {
			if ($(input).is('[data-tooltip]') && $(input).data('ui-tooltip')) {
				$(input).tooltip('enable');
			}
			var icon = $(input).next();
			if (icon.is('[data-tooltip]') && icon.data('ui-tooltip')) {
				icon.tooltip('enable');
			}
		},
		openOnFocus: false
	};
	$('div.calendar-time input,div.lms-ui-datetime input,input.calendar-time,input.lms-ui-datetime').each(function() {
		var options = datetimepickeroptions;
		if ($(this).hasClass('calendar-time-seconds') || $(this).hasClass('lms-ui-datetime-seconds')) {
			options.format = "Y/m/d H:i:s";
		}
		if ($(this).attr('data-format')) {
			options.format = $(this).attr('data-format');
		}
		if ($(this).attr('data-time-step')) {
			options.step = parseInt($(this).attr('data-time-step'));
		} else {
			options.step = lmsSettings.eventTimeStep
		}
		$(this).datetimepicker(options).attr("autocomplete", autocomplete);

		var that = this;
		// avoid datetimepicker ui control close after second click on trigger button
		var xdsoft_datetimepicker = $(this).data('xdsoft_datetimepicker');
		xdsoft_datetimepicker.on('open.xdsoft', function() {
			var body = $('body')[0];
			$([ body, window ]).off('mousedown.xdsoft');
			$([ body, window ]).on('mousedown.xdsoft', function arguments_callee6(e) {
				if ($(e.target).is('.ui-datepicker-trigger')) {
					return;
				}
				xdsoft_datetimepicker.trigger('close.xdsoft');
				$([body, window]).off('mousedown.xdsoft', arguments_callee6);
			})
			if (!$(that).val().length) {
				xdsoft_datetimepicker.find('.xdsoft_today_button').trigger('mousedown.xdsoft');
			}

			xdsoft_datetimepicker.trigger('afterOpen.xdsoft');
		});

		if (lmsSettings.openCalendarOnInputClick) {
			$(this).click(function () {
				$(this).datetimepicker('toggle');
			});
		} else {
			$(this).wrap('<div class="lms-ui-datetime-container"/>');
			$('<i class="lms-ui-icon-calendar ui-datepicker-trigger" title="' + $t('Click here to open calendar') + '"></i>')
				.insertAfter(this).click(function () {
				$(this).prev().datetimepicker('toggle');
			});
		}
	});

	init_multiselects('select.lms-ui-multiselect');

	$(document).on('mousedown mouseup', '[data-target-url]',
		function(e) {
			var elem = $(this);
			var target = $(e.target);
			if (target.closest('.lms-ui-ignore-target-url').length) {
				return;
			}
			if (e.type == 'mousedown') {
				elem.data('mousedown', Date.now());
				return;
			} else {
				if (Date.now() - parseInt(elem.data('mousedown')) >= 500) {
					e.preventDefault();
					return;
				}
			}
			var url = $(this).attr('data-target-url');
			var link = target.closest('a');
			var ifLink = (link.length && elem.find(link).length > 0);
			var ifButton = elem.find(target.closest('button')).length > 0;
			var ifNewWindow = (e.which == 2 || e.ctrlKey);
			var column = target.closest('td,.lms-ui-tab-table-column');

			if (ifButton || (ifLink && link.attr('href')) ||
				(column.length && column.is('.lms-ui-buttons,.buttons'))) {
				return;
			}

			if (ifNewWindow) {
				// new browser tab can be opened as hidden or tabid of new tab can be not initialised
				// so we have to clear sessionStorage in newly opened browser window/tab
				// this allows new created window/tab initialise its own tabid
				window.sessionStorage.clear();
				window.open(url);
				sessionStorage.setItem('tabId', lmsTabId);
			} else {
				location.href = url;
			}
		}
	);

	$('.lms-ui-button-clipboard:not([title])').attr('title', $t('Click copies to clipboard'));
	new ClipboardJS('.lms-ui-button-clipboard:not([data-clipboard-handler])');
	new ClipboardJS('.lms-ui-button-clipboard[data-clipboard-handler]', {
		text: function(trigger) {
			var e = $.Event('lms:clipboard:click');
			$(trigger).trigger(e);
			return e.result;
		}
	});

	if (tooltipsEnabled) {
		$(document).on('mouseenter', '[title]:not(.lms-ui-hint-rollover,.lms-ui-hint-toggle)', function () {
			var that = this;

			if ($(this).is('[data-tooltip]') || $(this).closest('.tox-tinymce,.tox-tinymce-aux').length ||
				$(this).prop('disabled') || $(this).is('[disabled]')) {
				return;
			}

			if (lms.settings.tooltipTimeout === 0) {
				$(this).attr('data-tooltip', $(this).attr('title')).removeAttr('title');

				return;
			}

			tooltipClass = '';
			if ($(this).hasClass('lms-ui-error') || $(this).hasClass('alert')) {
				tooltipClass += ' lms-ui-error';
				if ($(this).hasClass('bold')) {
					tooltipClass += ' bold';
				}
			} else if ($(this).hasClass('lms-ui-warning')) {
				tooltipClass += 'lms-ui-warning';
			} else if ($(this).hasClass('bold')) {
				tooltipClass += 'bold';
			}

			var title = $(this).attr('title');
			$(this).attr('data-tooltip', title).removeAttr('title');
			$(this).tooltip({
				items: '[data-tooltip]',
				content: title,
				show: false,
				hide: false,
				track: true,
				classes: {
					'ui-tooltip': tooltipClass
				},
				open: function() {
					if (lms.settings.tooltipTimeout > 0) {
						setTimeout(() => {
							if ($(that).data('ui-tooltip')) {
								$(that).tooltip('close');
							}
						}, lms.settings.tooltipTimeout * 1000);
					}
				},
				create: function () {
					$(this).tooltip('open');
				}
			});

			$(this).on('click', function() {
				if ($(this).data('ui-tooltip')) {
					$(this).tooltip('destroy');
				}
			});
		});
	}

	$(document).keydown(function(e) {
		if (e.key != 'Escape') {
			return;
		}
		$(':ui-tooltip').tooltip('close').toggleClass('open');
		disableFullScreenPopup();
		var tooltip = $('.lms-ui-hint-rollover[data-init="1"]').data('uiTooltip');
		if (tooltip && typeof(tooltip.tooltips) == 'object') {
			$.each(tooltip.tooltips, function(index) {
				$('#' + index).remove();
			});
		}
	});

	$(document).on('mouseenter', '.lms-ui-hint-rollover,.lms-ui-hint-toggle', function() {
		if ($(this).is('.ui-tooltip') || $(this).is('[data-init]')) {
			return;
		}
		if ($(this).is('.lms-ui-hint-rollover')) {
			initRolloverHints(this);
		} else {
			initToggleHints(this);
		}
	});

	const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;

	if (SpeechRecognition) {
		const recognition = new SpeechRecognition();

		recognition.continuous = true;
		recognition.lang = lmsSettings.uiLanguage.replace('_', '-');
		//recognition.interimResults = false;
		recognition.interimResults = true;
		recognition.maxAlternatives = 1;

		// Indeks pierwszego wyniku SpeechRecognition,
		// którego jeszcze nie zatwierdziliśmy w textarea.
		let committedResultIndex = 0;
		// Czy trwa rozpoznawanie.
		let recognizing = false;

		let textareaSelectionStart = 0;
		let textareaSelectionEnd = 0;

		let textareaInterimStart = null;
		let textareaInterimEnd = null;

		let tinyInterimNode = null;

		$('.lms-ui-button-speech-recognition').click(function() {
			var button = $(this);
			var input = $(button.attr('data-target'));
			var inputElem = input.get(0);
			var inputId = input.attr('id');
			var editor = tinyMCE.get(inputId);

			/**
			 * Zwraca aktywny edytor TinyMCE dla naszego TEXTAREA
			 * albo null, jeżeli TinyMCE nie jest aktywne.
			 */
			function getTinyMCEEditor()
			{
				if (typeof window.tinymce === 'undefined' || !inputElem.id) {
					return null;
				}

				const editor = tinymce.get(inputId);

				if (!editor ||
					!editor.initialized ||
					editor.isHidden()) {
					return null;
				}

				return editor;
			}

			/**
			 * Czy aktualnie pracujemy w TinyMCE?
			 */
			function isTinyMCE()
			{
				return getTinyMCEEditor() !== null;
			}

			function saveTextareaSelection()
			{
				textareaSelectionStart = inputElem.selectionStart;
				textareaSelectionEnd = inputElem.selectionEnd;
			}

			function removeTextareaInterim()
			{
				if (textareaInterimStart === null) {
					return;
				}

				inputElem.setRangeText(
					'',
					textareaInterimStart,
					textareaInterimEnd,
					'end'
				);

				textareaSelectionStart = textareaInterimStart;
				textareaSelectionEnd = textareaInterimStart;

				textareaInterimStart = null;
				textareaInterimEnd = null;
			}

			function setTextareaInterim(text)
			{
				removeTextareaInterim();

				if (!text) {
					return;
				}

				textareaInterimStart = textareaSelectionStart;

				inputElem.setRangeText(
					text,
					textareaSelectionStart,
					textareaSelectionEnd,
					'end'
				);

				textareaInterimEnd = textareaInterimStart + text.length;

				textareaSelectionStart = textareaInterimEnd;
				textareaSelectionEnd = textareaInterimEnd;

				inputElem.setSelectionRange(
					textareaSelectionStart,
					textareaSelectionEnd
				);
			}

			function commitTextareaText(text)
			{
				removeTextareaInterim();

				if (!text) {
					return;
				}

				inputElem.setRangeText(
					text,
					textareaSelectionStart,
					textareaSelectionEnd,
					'end'
				);

				textareaSelectionStart += text.length;
				textareaSelectionEnd = textareaSelectionStart;

				inputElem.setSelectionRange(
					textareaSelectionStart,
					textareaSelectionEnd
				);
			}

			function removeTinyInterim()
			{
				if (!tinyInterimNode) {
					return;
				}

				/*
				 * Kursor ustawiamy w miejscu, w którym znajdował się interim,
				 * a następnie usuwamy tymczasową zawartość.
				 */
				const editor = getTinyMCEEditor();

				if (!editor) {
					tinyInterimNode = null;
					return;
				}

				const parent = tinyInterimNode.parentNode;

				if (!parent) {
					tinyInterimNode = null;
					return;
				}

				const range = editor.getDoc().createRange();

				range.setStartBefore(tinyInterimNode);
				range.collapse(true);

				tinyInterimNode.remove();

				editor.selection.setRng(range);

				tinyInterimNode = null;
			}


			function setTinyInterim(text)
			{
				const editor = getTinyMCEEditor();

				if (!editor) {
					return;
				}

				if (tinyInterimNode && tinyInterimNode.isConnected) {
					/*
					 * Nie tworzymy kolejnego fragmentu.
					 * Podmieniamy aktualną hipotezę Chrome.
					 */
					tinyInterimNode.textContent = text;

					const range = editor.getDoc().createRange();

					range.selectNodeContents(tinyInterimNode);
					range.collapse(false);

					editor.selection.setRng(range);

					return;
				}

				if (!text) {
					return;
				}

				/*
				 * Tworzymy specjalny SPAN reprezentujący tylko bieżący interim.
				 */
				const doc = editor.getDoc();

				tinyInterimNode = doc.createElement('span');

				tinyInterimNode.setAttribute(
					'data-speech-recognition-interim',
					'1'
				);

				tinyInterimNode.textContent = text;

				/*
				 * Jeżeli coś było zaznaczone, zastępujemy zaznaczenie.
				 */
				const range = editor.selection.getRng();

				range.deleteContents();
				range.insertNode(tinyInterimNode);

				/*
				 * Kursor za tekstem interim.
				 */
				range.setStartAfter(tinyInterimNode);
				range.collapse(true);

				editor.selection.setRng(range);
			}

			function commitTinyText(text)
			{
				const editor = getTinyMCEEditor();

				if (!editor || !text) {
					return;
				}

				/*
				 * Jeżeli istnieje interim, zamieniamy jego SPAN
				 * bezpośrednio na zwykły tekst.
				 */
				if (tinyInterimNode && tinyInterimNode.isConnected) {
					const doc = editor.getDoc();

					const textNode = doc.createTextNode(text);

					tinyInterimNode.parentNode.replaceChild(
						textNode,
						tinyInterimNode
					);

					tinyInterimNode = null;

					/*
					 * Kursor za zatwierdzonym tekstem.
					 */
					const range = doc.createRange();

					range.setStartAfter(textNode);
					range.collapse(true);

					editor.selection.setRng(range);

					editor.nodeChanged();

					return;
				}

				/*
				 * Brak interim - normalne wstawienie w miejscu kursora.
				 */
				editor.insertContent(
					editor.dom.encode(text)
				);
			}

			function removeInterim()
			{
				if (isTinyMCE()) {
					removeTinyInterim();
				} else {
					removeTextareaInterim();
				}
			}

			function setInterim(text)
			{
				if (isTinyMCE()) {
					setTinyInterim(text);
				} else {
					setTextareaInterim(text);
				}
			}

			function commitText(text)
			{
				if (isTinyMCE()) {
					commitTinyText(text);
				} else {
					commitTextareaText(text);
				}
			}

			recognition.onstart = () => {
				recognizing = true;
				committedResultIndex = 0;

				if (!isTinyMCE()) {
					saveTextareaSelection();
				}

				button.addClass('active');
			};

			recognition.onresult = (event) => {
				let finalText = '';
				let interimText = '';

				/*
				 * Chrome przechowuje wszystkie wyniki bieżącej sesji.
				 *
				 * resultIndex mówi, od którego miejsca coś się zmieniło.
				 */
				for (let i = committedResultIndex; i < event.results.length; i++) {
					const result = event.results[i];
					const text = result[0].transcript;

					if (result.isFinal) {
						finalText += text;

						committedResultIndex = i + 1;
					} else {
						interimText += text;
					}
				}

				/*
				 * Jeżeli pojawił się FINAL, zastępuje bieżący interim.
				 */
				if (finalText) {
					commitText(finalText);
				}

				/*
				 * Potem pokazujemy nową hipotezę.
				 */
				if (interimText) {
					setInterim(interimText);
				}
			};

			recognition.onerror = (event) => {
				console.error(
					'SpeechRecognition error:',
					event.error
				);
			};

			recognition.onend = () => {
				recognizing = false;

				/*
				 * Chrome może zakończyć sesję mając jeszcze widoczny interim.
				 * Nie traktujemy go automatycznie jako final.
				 */
				removeInterim();

				button.removeClass('active');
			};

			if (recognizing) {
				recognition.stop();
			} else {
				recognition.start();
			}
		});
	} else {
		$('.lms-ui-button-speech-recognition').hide();
	}

	$(document).mouseup(function(e) {
		if (e.originalEvent && $(e.originalEvent.target).closest('.select2-dropdown').length) {
			e.stopPropagation();
			return;
		}

		var hintPopups = $('.lms-ui-hint-toggle.ui-tooltip');
		var hintTrigger = $(e.target).closest('.lms-ui-hint-toggle:not(.ui-tooltip)');
		var hintTriggers = $('.lms-ui-hint-toggle:not(.ui-tooltip).open');
		if ((!hintTrigger.length ||
				!hintTriggers.is(hintTrigger)) &&
			hintPopups.length &&
			!hintPopups.is(e.target) &&
			!hintPopups.has(e.target).length)
		{
			$('.lms-ui-hint-toggle[data-init="2"].open').filter(function() {
				return hintTrigger.length && !$(this).is(hintTrigger) || !hintTrigger.length;
			}).tooltip('close').toggleClass('open');
			disableFullScreenPopup();
		}
	});

	initAdvancedSelects('select.lms-ui-advanced-select');
	initAdvancedSelectsTest('select.lms-ui-advanced-select-test');

	init_comboboxes('.lms-ui-combobox');

	initDocumentViewers('.documentview');

	// we wanted to remove visual text selection effect earlier, but this caused
	// some selection editing problems, so we commented it out and left it for better times
//	$(document).on('keyup keydown', function(e) {
//		$('body').css('user-select', e.shiftKey ? 'none' : 'auto');
//	});

	initMultiChecks('table.lms-ui-multi-check,tbody.lms-ui-multi-check,div.lms-ui-multi-check');

	var dataTables = $('.lms-ui-datatable');
	dataTables.each(function() {
		var trStyle = $(this).closest('tr').attr('style');
		if (trStyle === undefined || !trStyle.match(/display:\s*none/)) {
			elementsToInitiate++;
		}
	});

	init_datatables(dataTables);

	init_titlebars('.lmsbox-titlebar');

	$('.customer-location').each(function() {
		var select = $(this);
		var rows = select.closest('.lms-ui-tab-container').find('.lms-ui-tab-table-row[data-location]');
		var locations = [...new Set(rows.get().flatMap(customerLocations))].sort((a, b) => a.localeCompare(b));
		if (!locations.length) {
			select.closest('.customer-location-filter').hide();
			return;
		}
		locations.forEach(location => this.add(new Option(location, 'location:' + location)));
		if (rows.get().some(row => !customerLocations(row).length)) {
			this.add(new Option($t("<!filter>— none —"), 'none'));
		}
		select.closest('.customer-location-filter').click(e => e.stopPropagation());

		if (select.closest('#customernodesbox').length) {
			select.change(function() {
				rows.each((i, row) => $(row).toggle(matchesCustomerLocation(row, this.value)));
				var contents = rows.closest('.lms-ui-tab-contents').get(0);
				if (contents && typeof contents.updateCheckAll === 'function') {
					contents.updateCheckAll();
				}
			});
		}
	});

	init_autolinker('.lms-ui-autolinker');

	$('.lms-ui-row-all-check').each(function() {
		$(this).click(function() {
			var checked = true;
			$.each($(this).find(':checkbox'), function(key, value) {
				var elem = $(value)[0];
				if (!key) {
					checked = !elem.checked;
				}
				elem.checked = checked;
			});
		});
		$(this).find('a').click(function(e) {
			e.stopPropagation();
		});
		$(this).find(':checkbox').click(function(e) {
			e.stopPropagation();
		});
	});

	$('.lms-ui-sortable-persistent').sortable({
		items: "> .lms-ui-sortable",
		//handle: ".lmsbox-titlebar",
		handle: ".lms-ui-sortable-handle",
		axis: "y",
		opacity: 0.9,
		update: function(event, ui) {
			data = {};
			data[$(this).attr('id') + '-order'] = $(this).sortable("toArray").join(';');
			savePersistentSettings(data);
		}
	});

	function selectableClickHandler(e) {
		if (!e.ctrlKey) {
			if (e.shiftKey) {
				var rows = $(this).parent().children('tr');
				var i = rows.index($(this).siblings('tr[data-prev-selected]')),
					j = rows.index(this);
				if (i > -1) {
					var selected = $(rows[i]).attr('data-prev-selected') == 'true' ? true : false;
					var start = Math.min(i, j);
					var stop = Math.max(i, j);
					for (i = start; i <= stop; i++) {
						if (selected) {
							$(rows[i]).addClass('ui-selecting');
						} else {
							$(rows[i]).removeClass('ui-selected');
						}
					}
				}
			} else {
				$(this).siblings('tr[data-prev-selected]').removeAttr('data-prev-selected');
				if ($(this).hasClass('ui-selected')) {
					$(this).removeClass('ui-selected');
					$(this).attr('data-prev-selected', false);
				} else {
					$(this).parents('table.lms-ui-selectable-draggable > tbody').children('tr').removeClass('ui-selected');
					$(this).addClass('ui-selecting');
					$(this).attr('data-prev-selected', true);
				}
			}
		} else {
			if ($(this).hasClass('ui-selected')) {
				$(this).removeClass('ui-selected');
			} else {
				$(this).addClass('ui-selecting');
			}
		}
		$(this).parents('table.lms-ui-selectable-draggable').data('ui-selectable')._mouseStop(null);
	}

	var draggable_options = {
		handle: "td",
		revert: "invalid",
		revertDuration: 300,
		helper: function() {
			var table = $(this).parents('table.lms-ui-selectable-draggable');
			if (!table.find('tr.ui-selected').length) {
				$(this).addClass('ui-selected');
			} else if (!$(this).hasClass('ui-selected')) {
				table.find('tr').removeClass('ui-selected');
				$(this).addClass('ui-selected');
			}
			table = table.clone();
			table.css('z-index', 100);
			table.find('tr:not(.ui-selected)').remove();
			table.find('tr').removeClass('ui-selected');
			return table;
		},
		start: function(event, ui) {
			$(this).parents('table.lms-ui-selectable-draggable').find('tr.ui-selected')
				.toggle();
		},
		stop: function(event, ui) {
			$(this).parents('table.lms-ui-selectable-draggable').find('tr.ui-selected:not(:visible)')
				.toggle();
		}
	};
	$('table.lms-ui-selectable-draggable > tbody > tr').draggable(draggable_options);

	var selectable_options = {
		filter: 'tbody > tr'
	};
	$('table.lms-ui-selectable-draggable').selectable(selectable_options);

	$('table.lms-ui-selectable-draggable > tbody > tr').click(selectableClickHandler);

	$('table.lms-ui-selectable-draggable:not(.lms-ui-not-droppable)').droppable({
		accept: function(draggable) {
			if (/lms-ui-droppable-([^\s]+)/.exec($(this).attr('class')) !== null) {
				var droppable = RegExp.$1;
				return $(draggable).parents('table.lms-ui-selectable-draggable')
					.hasClass('lms-ui-droppable-' + droppable);
			}
			return false;
		},
		classes: {
			"ui-droppable-hover": "lms-ui-selectable-draggable-hover",
			"ui-droppable-active": "lms-ui-selectable-draggable-active"
		},
		tolerance: "touch",
		drop: function(event, ui) {
			if (!ui.draggable.parents('table.lms-ui-selectable-draggable').is(this)) {
				var table = ui.draggable.parents('table.lms-ui-selectable-draggable');
				if (table.hasClass('lms-ui-datatable')) {
					$(this).DataTable().rows.add(table.DataTable().rows('.ui-selected').data()).draw();
					$(this).find('tbody > tr.ui-draggable').draggable('destroy');
					$(this).selectable('destroy');
					var rows = $(this).find('tbody > tr');
					rows.draggable(draggable_options);
					$(this).selectable(selectable_options);
					rows.unbind('click').click(selectableClickHandler);
					table.removeClass('ui-droppable-active').removeClass('lms-ui-selectable-draggable-active');
					table.DataTable().rows('.ui-selected').remove().draw();
				} else {
					var selected = ui.draggable.parent().find('.ui-selected');
					var handled = table.triggerHandler('lmsdrop', [ selected ]);
					if (handled === true) {
						selected.toggle().appendTo($(this));
					}
				}
			}
		}
	});

	// TEXT -> HTML (obsługa cytowań >, >>, > >, itp.)
	function lmsTextToHtml(text) {
		if (!text) {
			return '';
		}

		// normalizacja końców linii
		text = text.replace(/\r\n/g, '\n').replace(/\r/g, '\n');

		const lines = text.split('\n');
		let html = '';
		let currentQuoteLevel = 0;

		function escapeHtml(str) {
			return str
				.replace(/&/g, '&amp;')
				.replace(/</g, '&lt;')
				.replace(/>/g, '&gt;');
		}

		for (let i = 0; i < lines.length; i++) {
			let line = lines[i];

			if (/^\s*$/.test(line)) {
				if (currentQuoteLevel > 0) {
					// pusta linia KOŃCZY cytat:
					// zamykamy wszystkie otwarte blockquote
					while (currentQuoteLevel > 0) {
						html += '</blockquote>';
						currentQuoteLevel--;
					}
				}

				// pusta linia poza cytatem = odstęp między akapitami
				html += '<br /><br />';
				continue;
			}

			// wykrywanie cytowania: >, >>, > >, >   >, itp.
			const m = line.match(/^(\s*)((?:>\s*)+)(.*)$/);

			let level = 0;
			let content;

			if (m) {
				// liczba znaków ">" (ignorujemy spacje między nimi)
				level = (m[2].match(/>/g) || []).length;
				content = m[3].trimStart();
			} else {
				level = 0;
				content = line;
			}

			// dopasowanie liczby otwartych <blockquote>
			while (currentQuoteLevel < level) {
				html += '<blockquote>';
				currentQuoteLevel++;
			}
			while (currentQuoteLevel > level) {
				html += '</blockquote>';
				currentQuoteLevel--;
			}

			content = escapeHtml(content);

			html += content + '<br />';
		}

		// domknięcie wszystkich otwartych cytatów
		while (currentQuoteLevel > 0) {
			html += '</blockquote>';
			currentQuoteLevel--;
		}

		return html;
	}

	function lmsIsPlainTextHtml(html) {
		if (!html) {
			return true;
		}

		const tags = [...html.matchAll(/<\/?([a-z0-9]+)[^>]*>/gi)]
			.map(m => m[1].toLowerCase());

		if (!tags.length) {
			// brak tagów -> traktujemy jako zwykły tekst
			return true;
		}

		// dopuszczamy "tekstowe" tagi, jakie pojawiają się przy prostym tekście:
		// <br>, <blockquote>, <p>
		const allowed = {
			br: true,
			blockquote: true,
			p: true,
		};

		return tags.every(t => !!allowed[t]);
	}

	function lmsHtmlToText(html) {
		if (!html) {
			return '';
		}

		// jeśli NIE jest to "tekstowy HTML", nie ruszamy struktury (tylko normalizacja CRLF)
		if (!lmsIsPlainTextHtml(html)) {
			return html
				.replace(/\r\n/g, '\n').replace(/\r/g, '\n')
				.replace(/\n/g, '\r\n');
		}

		// tworzymy tymczasowy kontener DOM
		var container = document.createElement('div');
		container.innerHTML = html;

		let result = '';

		function appendText(str, quoteLevel) {
			if (!str) return;

			str = str.replace(/\r\n/g, '\n').replace(/\r/g, '\n');

			let lines = str.split('\n');

			for (let i = 0; i < lines.length; i++) {
				let line = lines[i];

				// pomijamy linie składające się tylko z whitespace'ów
				if (line.trim() === '') {
					result += '\n';
					continue;
				}

				const atLineStart = (result.length === 0 || result.endsWith('\n'));

				if (atLineStart && quoteLevel > 0) {
					result += '>'.repeat(quoteLevel) + ' ';
				}

				result += line;

				if (i < lines.length - 1) {
					result += '\n';
				}
			}
		}

		function walk(node, quoteLevel) {
			if (node.nodeType === Node.TEXT_NODE) {
				// ignorujemy czysto-białe text-node'y (whitespace z formatowania HTML)
				if (node.nodeValue.trim() === '') {
					return;
				}
				appendText(node.nodeValue, quoteLevel);

			} else if (node.nodeType === Node.ELEMENT_NODE) {
				const tag = node.nodeName.toLowerCase();

				if (tag === 'br') {
					result += '\n';
					return;
				}

				if (tag === 'blockquote') {
					// nowy poziom cytowania; dbamy tylko, żeby zaczynać od nowej linii
					if (result.length && !result.endsWith('\n')) {
						result += '\n';
					}

					walkChildren(node, quoteLevel + 1);

					// po cytacie kończymy linię, ale nie dokładamy pustego wiersza
					if (!result.endsWith('\n')) {
						result += '\n';
					}
					return;
				}

				// inne tagi – traktujemy jako zwykły tekst (teoretycznie tu nie trafimy,
				// bo lmsIsPlainTextHtml dopuszcza tylko br / blockquote)
				walkChildren(node, quoteLevel);
			}
		}

		function walkChildren(node, quoteLevel) {
			for (let child = node.firstChild; child; child = child.nextSibling) {
				walk(child, quoteLevel);
			}
		}

		walkChildren(container, 0);

		// rozbijamy na linie, czyścimy "puste wiersze" między poziomami cytowań
		let lines = result.split('\n');
		let cleaned = [];

		for (let i = 0; i < lines.length; i++) {
			const line = lines[i];

			// pusta linia między dwoma liniami cytowanymi -> pomijamy
			if (
				line.trim() === '' &&
				i > 0 && i < lines.length - 1 &&
				/^>+ /.test(lines[i - 1]) &&
				/^>+ /.test(lines[i + 1])
			) {
				continue;
			}

			cleaned.push(line);
		}

		result = cleaned.join('\n');

		// redukcja nadmiarowych pustych wierszy (więcej niż 2 -> 2)
		result = result.replace(/\n{3,}/g, '\n\n');

		result = result.trimEnd();

		// zamiana \n na \r\n dla textarea
		return result.replace(/\n/g, '\r\n');
	}

	function init_visual_editor(id) {
		const width = window.screen.width * window.devicePixelRatio;
		const fontSize = width >= 3840 ? 12 : (width >= 2560 ? 11 : (width >= 1920 ? 9 : 8));

		tinymce.init({
			selector: '#' + id,
			deprecation_warnings: false,
			init_instance_callback: function (ed) {
				var textarea = $(ed.getElement());
				if (textarea.hasClass('lms-ui-error') || textarea.hasClass('alert')) {
					textarea.siblings('.tox-tinymce').addClass('lms-ui-error');
				} else if (textarea.hasClass('lms-ui-warning')) {
					textarea.siblings('.tox-tinymce').addClass('lms-ui-warning');
				}
				if (elementsToInitiate > 0) {
					elementsToInitiate--;
					if (!elementsToInitiate) {
						show_pagecontent();
					}
				}
			},
			language: lmsSettings.language,
			language_url: lmsSettings.language == 'en' ? null : 'js/tinymce5/langs/' + lmsSettings.language + '.js',
			// TinyMCE 4
			//skin_url: 'css/tinymce4',
			//content_css: 'css/tinymce4/lms/content.css',
			//theme: "modern",
			//plugins: "preview,autoresize,contextmenu,fullscreen,searchreplace,table,image,link,anchor,textcolor,autosave,paste",
			// TinyMCE 5
			skin_url: 'css/tinymce5',
//			content_css: 'css/tinymce5/content.min.css',
			license_key: 'gpl',
			plugins: "preview,autoresize,fullscreen,searchreplace,table,image,link,anchor,autosave",
			//fullscreen_native: true,
			// #########
			toolbar1: 'formatselect | bold italic strikethrough forecolor backcolor | link anchor image ' +
				'| alignleft aligncenter alignright alignjustify  | numlist bullist outdent indent ' +
				'| removeformat',
			image_advtab: true,
			height: 250,
			width: '100%',
			resize: 'both',
			branding: false,
			paste_data_images: true,
			relative_urls : false,
			remove_script_host : false,
			forced_root_block : false,
			entity_encoding: 'raw',
			browser_spellcheck: true,
			//context_menu: false,
			content_style: 'body {' +
					'font-family: Arial, Helvetica, sans-serif;' +
					'font-size: ' + fontSize + 'pt;' +
					'line-height: 1.5;' +
				'}',

			file_picker_callback: function(callback, value, meta) {
				if (meta.filetype == 'image') {
					$('#tinymce-image-upload').trigger('click');
					$('#tinymce-image-upload').on('change', function() {
						var file = this.files[0];
						var reader = new FileReader();
						reader.onload = function(e) {
							callback(e.target.result, {
								alt: ''
							});
						};
						reader.readAsDataURL(file);
					});
				}
			},
			setup: function (ed) {
				ed.on('BeforeSetContent', function (e) {
					if (typeof e.content !== 'string') {
						return;
					}

					// TEXT -> HTML (przełączenie z textarea na edytor)
					if (e.format === 'text') {
						e.content = lmsTextToHtml(e.content);
						e.format = 'html';
						return;
					}

					// "goły" tekst "udający" html (bez tagów) -> potraktuj jak TEXT
					if (e.format === 'html') {
						if (!/<[a-z!\/][^>]*>/i.test(e.content)) {
							e.content = lmsTextToHtml(e.content);
						}
					}
				}).on('FullscreenStateChanged', function (e) {
					$('.lms-ui-main-document').css('overflow', e.state ? 'visible' : '');
				});
			}
		});
	}

	function remove_visual_editor(id) {
		var editor = tinymce.get(id);
		if (editor != null) {
			var $textarea = $('#' + id);

			// 1) pobieramy HTML z edytora
			var html = editor.getContent({ format: 'html' });

			// 2) konwertujemy HTML -> TEXT
			var text = lmsHtmlToText(html);

			// 3) oznaczamy wewnętrzną aktualizację, żeby change handler nie odpalał setContent
			$textarea.data('lmsInternalUpdate', true);

			// 4) usuwamy edytor (TinyMCE nadpisze textarea HTML-em, ale zaraz go zastąpimy)
			editor.remove();

			// 5) nadpisujemy textarea **tekstem**
			$textarea.val(text);

			// 6) zdejmujemy flagę
			$textarea.data('lmsInternalUpdate', false);
		}
	}

	function hide_visual_editor(id) {
		var editor = tinymce.get(id);
		if (editor != null) {
			remove_visual_editor(id);
		}
	}

	function toggle_visual_editor(id) {
		var editor = tinymce.get(id);
		if (editor == null) {
			init_visual_editor(id);
		} else {
			remove_visual_editor(id);
		}
	}

	function show_visual_editor(id) {
		var editor = tinymce.get(id);
		if (editor == null) {
			init_visual_editor(id);
		} else {
			if (editor.isHidden()) {
				editor.show();
			}
		}
	}

	var editors = $('textarea.lms-ui-wysiwyg-editor');
	if (editors.length) {
		editors.each(function() {
			var parent = $(this).parent();
			var textareaid = $(this).uniqueId().attr('id');
			var wysiwyg = $(this).attr('data-wysiwyg');
			var inputname;
			var helpdesk = $(this).is('.lms-ui-helpdesk');
			var form = $(this).attr('form');

			wysiwyg = (wysiwyg !== undefined && wysiwyg == 'true') || (wysiwyg === undefined &&
				((helpdesk && lmsSettings.helpdeskWysiwygEditor) || (!helpdesk && lmsSettings.wysiwygEditor)));
			$(this).data('wysiwyg', wysiwyg);
			if ($(this).attr('name').match(/^([^\[]+)(\[[^\[]+\])$/i)) {
				inputname = RegExp.$1 + '[wysiwyg]' + RegExp.$2;
			} else {
				inputname = $(this).closest('form').attr('name') + '[wysiwyg]';
			}
			$(this).wrap('<div class="lms-ui-wysiwyg-editor"/>')
				.parent().prepend('<label>' +
					'<input type="hidden" name="' + inputname + '"' +
					(form ? ' form="' + form + '"' : '') + ' value="false">' +
					'<input type="checkbox" name="' + inputname +
					'"' + (form ? ' form="' + form + '"' : '') +
					' value="true"' + (wysiwyg ? ' checked' : '') + '>' + $t('visual editor') +
					'</label>');
			// it is required as textarea changed value is not propagated automatically to editor instance content
			$(this).change(function(e) {
				var $textarea = $(this);

				// jeśli zmiana pochodzi z remove_visual_editor (TinyMCE -> textarea),
				// to nie aktualizujemy z powrotem edytora, żeby nie robić podwójnej konwersji
				if ($textarea.data('lmsInternalUpdate')) {
					return;
				}

				var editor = tinymce.get(textareaid);
				if (editor) {
					// mówimy wprost, że ustawiamy TEXT,
					// żeby BeforeSetContent użyło lmsTextToHtml
					editor.setContent($textarea.val(), { format: 'text' });
				}
			});
			$('[name="' + inputname + '"]:checkbox', parent).click(function() {
				toggle_visual_editor(textareaid);
			});
			if (wysiwyg) {
				elementsToInitiate++;
				toggle_visual_editor(textareaid);
			}
			$(this).on('lms:visual_editor_change_required', function(e, data) {
				if (data.ifShow) {
					show_visual_editor($(this).attr('id'));
					$('[name="' + inputname + '"]').prop('checked', true);
				} else {
					hide_visual_editor($(this).attr('id'));
					$('[name="' + inputname + '"]').prop('checked', false);
				}
			});
		});

		editors.filter('[data-wysiwyg="true"]').each(function() {
			init_visual_editor($(this).attr('id'));
		});
	}

	$('[data-sort-handle]').each(function() {
		var table = $(this).closest('.lms-ui-tab-table');
		var header = $(this);
		var handle = header.attr('data-sort-handle');
		var items = table.find('.lms-ui-tab-table-row:not(.header)');

		function sortItems(property, propertyType, order) {
			items.sort(function (a, b) {
				if (propertyType === 'integer') {
					if (order === 'asc') {
						return $(a).attr('data-' + property) - $(b).attr('data-' + property);
					} else {
						return $(b).attr('data-' + property) - $(a).attr('data-' + property);
					}
				} else {
					if (order === 'asc') {
						return $(a).attr('data-' + property).localeCompare($(b).attr('data-' + property));
					} else {
						return $(b).attr('data-' + property).localeCompare($(a).attr('data-' + property));
					}
				}
			}).appendTo(table);

			var sortInfo = {
				"data-sort-property": property,
				"data-sort-order": order
			}

			header.attr(sortInfo);

			table.find('.order-icon').removeClass("lms-ui-icon-desc-order lms-ui-icon-asc-order");
			table.find('.order-toggle[data-sort-property="' + property + '"]').find('.order-icon').addClass('lms-ui-icon-' + order + '-order');

			setStorageItem(handle + '-sort-info', JSON.stringify(sortInfo), 'local');
		}

		header.find('.order-toggle').click(function () {
			var property = header.attr('data-sort-property');
			var order = header.attr('data-sort-order');
			var newProperty = $(this).attr('data-sort-property');
			var propertyType = $(this).attr('data-sort-property-type');

			if (!propertyType) {
				propertyType = 'string';
			}

			if (newProperty !== property) {
				order = 'asc';
			} else {
				order = order === 'asc' ? 'desc' : 'asc';
			}

			sortItems(newProperty, propertyType, order);
		});

		var sortInfo = getStorageItem(handle + '-sort-info', 'local')
		if (sortInfo) {
			try {
				sortInfo = JSON.parse(sortInfo);
			} catch (e) {
				sortInfo = {};
			}
		} else {
			sortInfo = {};
		}
		if (!sortInfo.hasOwnProperty("data-sort-property") || !sortInfo.hasOwnProperty("data-sort-order")) {
			sortInfo = {
				"data-sort-property": header.attr('data-sort-property'),
				"data-sort-order": header.attr('data-sort-order')
			}
		}

		var propertyType = header.find('.order-toggle[data-sort-property="' + sortInfo['data-sort-property'] + '"]').first().attr('data-sort-property-type');
		if (!propertyType) {
			propertyType = 'string';
		}
		sortItems(sortInfo["data-sort-property"], propertyType, sortInfo["data-sort-order"]);
	});

	if (!elementsToInitiate) {
		show_pagecontent();
	}

/*
	var matches = navigator.appVersion.match(/(chrome\/[0-9]+)/i);
	if (matches && typeof(matches) === 'object' && parseInt(matches[0].split('/')[1]) >= 69) {
		$('[autocomplete="off"]').attr('autocomplete', 'new-password');
	}
*/

	$(document).click(function(e) {
		if ($(e.target).is('.lms-ui-button') || $(e.target).closest('.lms-ui-suggestion-item').length) {
			return;
		}
		var list_container = $(e.target).closest('.lms-ui-list-container');

		if (list_container.length) {
			$('.lms-ui-list-suggestion-container input').each(function() {
				if (!$(this).closest('.lms-ui-list-container').is(list_container)) {
					// hide search input
					$(this).hide().prev().show().closest('.lms-ui-list-container').css('flex-direction', 'row')
						.find('ul').css({
							'margin-block-start': '0',
							'margin-block-end': '0'
						});
				}
			});

			if ($(e.target).is('.lms-ui-list-unlink')) {
				if (list_container.is('.disabled')) {
					return;
				}
				var unlink_button = $(e.target);
				var list_elem = $(unlink_button).closest('li');
				var list = $(unlink_button).closest('.lms-ui-list');
				list_elem.remove();
				list.toggle(list.find('li').length > 0);
				list_container.find('.lms-ui-list-suggestion').focus();

				list_container.trigger('lms:list_updated', { list: list.find('li') });
			}
			return;
		}
		$('.lms-ui-list-suggestion-container input').each(function() {
			$(this).keypress(function(e) {
				if (e.key == 'Enter') {
					e.preventDefault();
					e.stopPropagation();
				}
			});

			// hide search input
			$(this).hide().prev().show().closest('.lms-ui-list-container').css('flex-direction', 'row')
				.find('ul').css({
					'margin-block-start': '0',
					'margin-block-end': '0'
				});
		});
	});

	$('.lms-ui-list-suggestion-container a').click(function(e) {
		var list_container = $(e.target).closest('.lms-ui-list-container');
		if (list_container.is('.disabled')) {
			return;
		}

		// show search input
		$(this).hide().next().show().focus().closest('.lms-ui-list-container').css('flex-direction', 'column')
			.find('ul').css({
				'margin-block-start': '0.5em',
				'margin-block-end': '0.5em'
			});
	});

	// disables jquery-ui tooltip after any key press in ui control
	$(document).on('keypress', "[data-tooltip]:ui-tooltip", function() {
		$(this).tooltip('disable');
	});

	$('button[type="submit"]').each(function() {
		var form = $(this).attr('form') ? $('form#' + $(this).attr('form')) : $(this).closest('form');
		var button = $(this);
		form.submit(function() {
			if (!$(this).attr('data-form-validation-failed')) {
				button.prop('disabled', !form.is('[target="_blank"]'));
			}
			$(this).removeAttr('data-form-validation-failed');
		}).on('lms:form_validation_failed', function() {
			$(this).attr('data-form-validation-failed', true);
			button.prop('disabled', false);
		});
	});

	$('a[data-confirmation-text], button[data-confirmation-text]').click(function() {
		var btn = $(this);
		confirmDialog($(this).attr('data-confirmation-text')).done(function() {
			location.href = btn.attr('data-href');
		});
		return false;
	});

	window.addEventListener('message', function(e) {
		if (e.origin !== window.location.origin || !e.data || typeof e.data !== 'object') {
			return;
		}
		if (e.data.hasOwnProperty('targetValue') && e.data.hasOwnProperty('targetSelector')) {
			var elem = $(e.data.targetSelector);
			elem.val(e.data.targetValue);
			updateAdvancedSelectsTest(elem);
			activateAdvancedSelectTest(elem);
		}
	}, false);

	$(':input').on('invalid', function() {
		var hiddenParent = $(this).parents().filter(function() {
			return $(this).css('display') === 'none';
		}).first();
		if (hiddenParent.length) {
			hiddenParent.show().get(0).scrollIntoView({
				block: "center"
			});
		}
	});

	initAutoGrow('.lms-ui-autogrow');
	initAutoComplete('.lms-ui-autocomplete');
});

function restoreStringSortable(sortable, value) {
	$.each(value.split(';'), function(key, value) {
		if (value.length && value.match(/^[a-z0-9\-]+$/i)) {
			$('#' + value).appendTo('#' + sortable);
		}
	});
}

function restoreSortable(sortable, value) {
	switch (typeof(value)) {
		case 'string':
			if (!value.length || value == 'null') {
				return;
			}
			restoreStringSortable(sortable, value);
			break;
		case 'object':
			$.each(value, function(key, item) {
				restoreStringSortable(key, item);
			});
			break;
		default:
			return;
	}
}
