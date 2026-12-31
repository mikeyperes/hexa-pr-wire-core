(function () {
    'use strict';
    /* The Approvals tab: saves its settings and makes a new key, in place. */

    /* Sends one action and returns its data, or throws the server's own reason. */
    function send(data) {
        var body = new URLSearchParams(data);
        body.set('_ajax_nonce', window.hprwcApprovals.nonce);
        body.set('nonce', window.hprwcApprovals.nonce);
        return fetch(window.hprwcApprovals.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (response) { return response.json(); })
            .then(function (answer) {
                if (!answer || !answer.success) throw new Error((answer && answer.data && answer.data.message) || 'The request failed.');
                return answer.data;
            });
    }

    /* Runs one button's action and shows its result on the button and beside it. */
    function run(button, data, done) {
        var form = button.closest('[data-hprwc-approvals]');
        var status = form.querySelector('[data-hprwc-approvals-status]');
        var states = window.HexaWpCoreDynamicButton;
        button.disabled = true;
        if (states) states.start(button);
        send(data).then(function (report) {
            var key = form.querySelector('[data-hprwc-approvals-key]');
            if (key && report.key) key.textContent = report.key;
            if (status) status.textContent = report.message || '';
            if (states) states.success(button, done);
        }).catch(function (error) {
            if (status) status.textContent = error.message;
            if (states) states.error(button, null, false);
        }).finally(function () { button.disabled = false; });
    }

    document.addEventListener('click', function (event) {
        var save = event.target.closest('.hprwc-approvals-save');
        var fresh = event.target.closest('.hprwc-approvals-new-key');
        if (!save && !fresh) return;
        event.preventDefault();
        var form = (save || fresh).closest('[data-hprwc-approvals]');
        if (save) {
            run(save, {
                action: 'hprwc_save_approvals',
                enabled: form.querySelector('[name="enabled"]').checked ? '1' : '0',
                notice_url: form.querySelector('[name="notice_url"]').value
            }, 'Approval settings saved');
        } else if (window.confirm('Make a new key? The caller stops working until it gets the new one.')) {
            run(fresh, { action: 'hprwc_new_approvals_key' }, 'New key made');
        }
    });

    document.addEventListener('submit', function (event) {
        if (event.target.closest('[data-hprwc-approvals]')) event.preventDefault();
    });
})();
