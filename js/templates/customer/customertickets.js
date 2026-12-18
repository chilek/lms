/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2019 LMS Developers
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

$(function() {
	$('#customertickets').find('.delete-ticket, .remove-ticket').click(function() {
		var button = $(this);
		var message = button.is('.remove-ticket') ? $t('Delete permanently') : $t('Delete');
		confirmDialog(message + '?' + confirmationResourceList([button.attr('data-delete-label')])).done(function() {
			location.href = button.attr('href');
		});
		return false;
	});
});

$(function() {
	$('.ticket-image-gallery').click(function () {
		var btn = this;
		$.ajax({
			url: "?m=rtticketview&api=1&ajax=1&op=get-image-gallery&id=" +
				parseInt($(this).attr('data-ticket-id')),
			method: "GET",
			dataType: "json",
			success: function (data) {
				if (data.length) {
					showGallery(data);
				} else {
					$(btn).hide();
				}
			}
		})
		return false;
	})
})
