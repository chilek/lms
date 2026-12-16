// npm install --no-save jsdom@26 jquery@3 && node --test tests/ui/multi-check.test.cjs
const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');
const { JSDOM } = require('jsdom');
const jquery = require('jquery');

function source(path) {
    return readFileSync(resolve(__dirname, '../..', path), 'utf8');
}

const ui = source('js/jquery.js');

function fixture(t, html) {
    const dom = new JSDOM(html, { runScripts: 'outside-only', url: 'https://lms.invalid/' });
    const w = dom.window;
    t.after(() => w.close());
    const $ = w.$ = jquery(w);
    // jsdom has no layout. The location filters hide an ancestor of each checkbox.
    $.expr.pseudos.visible = element => {
        for (let node = element; node; node = node.parentElement) {
            if (node.style.display === 'none') return false;
        }
        return true;
    };
    w.eval(ui.match(/function initMultiChecks\(selector\)[\s\S]*?\n\}/)[0]);
    w.initMultiChecks('tbody.lms-ui-multi-check,div.lms-ui-multi-check');
    const click = (element, shiftKey = false) =>
        element.dispatchEvent(new w.MouseEvent('click', { bubbles: true, shiftKey }));
    return { w, $, click, boxes: $('input.lms-ui-multi-check'), all: $('input.lms-ui-multi-check-all')[0] };
}

function customerList(t, tab) {
    const nodes = tab === 'customernodesbox';
    const formName = nodes ? 'custnodeslist' : tab;
    const field = nodes ? 'marks' : tab;
    const rows = ['A', 'B', nodes ? 'A' : 'B', '', 'A'].map((location, i) => `
        <div class="lms-ui-tab-table-row" data-location="${location}" data-location2="${!nodes && i === 2 ? 'A' : ''}"
            data-tariff-type="${i === 1 ? 2 : 1}" data-expired="0" data-commited="1" data-downceil="0" data-upceil="0">
            <input type="checkbox" class="lms-ui-multi-check" form="${formName}-form"
                name="${field}[${i + 1}]" value="${i + 1}">
        </div>`).join('');
    const view = fixture(t, `
        <form name="${formName}" id="${formName}-form" method="post"></form>
        <div class="lms-ui-tab-container" id="${tab}">
            <label class="customer-location-filter"><select class="customer-location"><option value=""></option></select></label>
            <select class="assignment-type"><option value=""></option><option value="2">Type 2</option></select>
            <select class="document"><option></option></select>
            <select class="separate-document"><option></option></select>
            <select class="period-selection"><option></option></select>
            <div class="lms-ui-tab-contents lms-ui-multi-check">
                ${rows}
                <select id="groupselect"><option value="7"></option></select>
                <button class="delete-assignments"></button><button class="suspend-assignments"></button>
                <label><input type="checkbox" class="lms-ui-multi-check-all"></label>
            </div>
        </div>`);
    const { w, $ } = view;
    const form = w.document[formName] = w.document.forms[formName];
    const submissions = [];
    form.submit = () => submissions.push([form.getAttribute('action'), [...new w.FormData(form)]]);
    w.$t = text => text;
    w.eval(ui.match(/function customerLocations\(row\)[\s\S]*?function matchesCustomerLocation[\s\S]*?\n\}/)[0]);
    w.eval(ui.match(/\$\('\.customer-location'\)\.each\([\s\S]*?\n\t\}\);/)[0]);
    if (nodes) {
        w.eval(source('js/templates/customer/customernodesbox.js'));
    } else {
        const template = source('templates/default/customer/customerassignments.html');
        w.tab_elem = $('#' + tab);
        w.setStorageItem = () => {};
        w.confirmDialog = () => $.Deferred().resolve();
        const script = template.slice(template.indexOf('function updateAssignments()'),
            template.indexOf('function updateDataset'));
        w.eval(script
            .replace(/\{if ConfigHelper::[\s\S]*?\{\/if\}/g, '')
            .replaceAll('{$speed_unit_type}', '1000').replaceAll('{$speed_unit_aggregation_threshold}', '5')
            .replaceAll('{$tab_id}', tab).replaceAll('{$customerinfo.id}', '42'));
    }
    return { ...view, submissions, filter: value => $('.customer-location').val(value).trigger('change') };
}

for (const tab of ['customernodesbox', 'customerassignments']) {
    test(tab + ' / Shift range submits only visible IDs for bulk actions', t => {
        const { w, $, click, boxes, all, filter, submissions } = customerList(t, tab);
        click(boxes[1]);
        filter('location:A');
        assert.equal(boxes[1].checked, false);
        click(boxes[0]);
        click(boxes[4].parentElement, true);
        assert.equal(all.checked, true);

        if (tab === 'customernodesbox') {
            w.setstatus(1);
            w.setstatus(0);
            w.setwarning(1);
            w.setwarning(0);
            w.setgroup('setgroup');
            w.setgroup('unsetgroup');
            assert.deepEqual(submissions.map(([action]) => action), [
                '?m=nodeset&access=1', '?m=nodeset', '?m=nodewarn&warning=1', '?m=nodewarn',
                '?m=nodegroup&action=setgroup&groupid=7', '?m=nodegroup&action=unsetgroup&groupid=7'
            ]);
        } else {
            $('.delete-assignments').trigger('click');
            $('.suspend-assignments').trigger('click');
            assert.deepEqual(submissions.map(([action]) => action), [
                '?m=customerassignmentdel', '?m=customerassignmentedit&action=suspend&cid=42'
            ]);
        }
        const field = tab === 'customernodesbox' ? 'marks' : 'customerassignments';
        for (const [, data] of submissions) {
            assert.deepEqual(data, ['1', '3', '5'].map(id => [field + '[' + id + ']', id]));
        }
    });

    test(tab + ' / reverse Shift unchecks visible rows without firing changes on hidden ones', t => {
        const { click, boxes, all, filter } = customerList(t, tab);
        filter('location:A');
        click(all);
        assert.deepEqual(boxes.filter(':checked').get(), [boxes[0], boxes[2], boxes[4]]);
        const changed = [];
        boxes.on('change', event => changed.push(event.target.value));
        click(boxes[4].parentElement);
        click(boxes[0], true);
        assert.deepEqual(changed, ['5', '3', '1']);
        assert.equal(all.checked, false);
        filter('');
        assert.equal(boxes.filter(':checked').length, 0);
    });
}

test('a filtered anchor cannot start a range, and resetting the filter restores all rows', t => {
    const { click, boxes, filter } = customerList(t, 'customernodesbox');
    click(boxes[1]);
    filter('location:A');
    click(boxes[4].parentElement, true);
    assert.equal(boxes.filter(':checked').length, 0);
    click(boxes[0]);
    click(boxes[4], true);
    filter('');
    click(boxes[4].parentElement, true);
    assert.equal(boxes.filter(':checked').length, 5);
});

test('Shift uses the current row order after sorting a filtered table', t => {
    const { $, click, boxes, filter } = customerList(t, 'customernodesbox');
    $('.lms-ui-tab-contents').addClass('lms-ui-datatable');
    filter('location:A');
    click(boxes[0]);
    boxes[0].parentElement.before(boxes[2].parentElement);
    click(boxes[4], true);
    assert.deepEqual(boxes.filter(':checked').get(), [boxes[0], boxes[4]]);
});

test('combined liability filters with no results cannot submit an empty bulk operation', t => {
    const { $, filter, click, all, submissions } = customerList(t, 'customerassignments');
    filter('location:A');
    click(all);
    $('.assignment-type').val('2').trigger('change');
    $('.delete-assignments, .suspend-assignments').trigger('click');
    assert.deepEqual(submissions, []);
    assert.equal(all.checked, false);
    click(all);
    assert.equal(all.checked, false);
});

test('document lists explicitly include collapsed attachments in Shift and check all', t => {
    const { boxes, all, click } = fixture(t, `<table>
        <tbody class="lms-ui-multi-check lms-ui-multi-check-hidden">
            <tr><td><input type="checkbox" class="lms-ui-multi-check">
                <div style="display: none"><input type="checkbox" class="lms-ui-multi-check"></div></td></tr>
            <tr><td><input type="checkbox" class="lms-ui-multi-check"></td></tr>
        </tbody>
        <tfoot><tr><td><input type="checkbox" class="lms-ui-multi-check-all"></td></tr></tfoot>
    </table>`);
    click(boxes[0]);
    click(boxes[2], true);
    assert.equal(boxes[1].checked, true);
    assert.equal(all.checked, true);
    click(all);
    assert.equal(boxes.filter(':checked').length, 0);
});
