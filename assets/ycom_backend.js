/**
 * Shows the group fields only where they apply: group permissions narrow the "logged-in users only"
 * case, and the group list itself only matters for the "in every / in one group" types.
 *
 * Used by the article permission panel in the structure sidebar and by the media pool form.
 */
(function () {
    var AUTH_TYPE = 'select[name="ycom_auth_type"]';
    var GROUP_TYPE = 'select[name="ycom_group_type"]';
    var GROUPS = 'select[name^="ycom_groups"]';

    /** Shows or hides the form row of a field; the rows are styled by the core, so `hidden` alone would not hide them. */
    function toggleRow(select, visible) {
        var row = select && select.closest('.rex-field, .form-group');
        if (row) {
            row.style.display = visible ? '' : 'none';
        }
    }

    function syncFields(authType) {
        var scope = authType.form || document;
        var groupType = scope.querySelector(GROUP_TYPE);
        var restricted = '1' === authType.value;

        toggleRow(groupType, restricted);
        toggleRow(scope.querySelector(GROUPS), restricted && groupType && ('1' === groupType.value || '2' === groupType.value));
    }

    function syncAll(root) {
        root.querySelectorAll(AUTH_TYPE).forEach(syncFields);
    }

    // the fields arrive with the page and again with every part of it that is loaded later
    document.addEventListener('rex:ready', function (event) {
        syncAll(event.target instanceof Element ? event.target : document);
    });

    document.addEventListener('change', function (event) {
        if (event.target instanceof Element && event.target.matches(AUTH_TYPE + ', ' + GROUP_TYPE)) {
            syncAll(event.target.form || document);
        }
    });
})();
