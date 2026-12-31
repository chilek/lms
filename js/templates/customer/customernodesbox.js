/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2018 LMS Developers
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

function submitCustomerNodes(action) {
	var contents = $('#customernodesbox .lms-ui-tab-contents')[0];
	if (contents.updateCheckAll()) {
		document.custnodeslist.action = action;
		document.custnodeslist.submit();
	}
}

function setstatus(access) {
	submitCustomerNodes(access ? '?m=nodeset&access=1' : '?m=nodeset');
}

function setwarning(warning) {
	submitCustomerNodes(warning ? '?m=nodewarn&warning=1' : '?m=nodewarn');
}

function setgroup(act) {
	submitCustomerNodes('?m=nodegroup&action=' + act + '&groupid=' + $('#groupselect').val());
}

$(function() {
	$('.delete-node').click(function() {
		confirmDialog($t("Are you sure, you want to remove node '$a' from database?", $(this).prev().val()), this).done(function () {
			location.href = $(this).attr('href');
		});
		return false;
	});
});
