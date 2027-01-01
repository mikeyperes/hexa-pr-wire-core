(function () {
    'use strict';
    /* The Podcasts tab: sends one decision about one podcast, in place. */

    /* Sends the decision with the ticked outlets and shows the answer on the button and under it. */
    function decide(button, decision, done) {
        var form = button.closest('[data-hprwc-podcast]');
        var status = form.querySelector('[data-hprwc-podcast-status]');
        var states = window.HexaWpCoreDynamicButton;
        var outlets = Array.prototype.map.call(form.querySelectorAll('[name="outlets"]:checked'), function (box) { return box.value; });
        var body = new URLSearchParams({ action: 'hprwc_podcast_decide', _ajax_nonce: window.hprwcPodcasts.nonce, nonce: window.hprwcPodcasts.nonce, podcast: form.dataset.hprwcPodcast, decision: decision, outlets: outlets.join(',') });
        button.disabled = true;
        if (states) states.start(button);
        fetch(window.hprwcPodcasts.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (response) { return response.json(); })
            .then(function (answer) {
                if (!answer || !answer.success) throw new Error((answer && answer.data && answer.data.message) || 'The request failed.');
                status.textContent = answer.data.message;
                if (states) states.success(button, done);
            })
            .catch(function (error) {
                status.textContent = error.message;
                if (states) states.error(button, null, false);
            })
            .finally(function () { button.disabled = false; });
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest('.hprwc-podcast-approve, .hprwc-podcast-outlets, .hprwc-podcast-decline');
        if (!button) return;
        event.preventDefault();
        if (button.classList.contains('hprwc-podcast-approve')) decide(button, 'approve', 'Podcast approved');
        else if (button.classList.contains('hprwc-podcast-outlets')) decide(button, 'outlets', 'Outlets saved');
        else if (window.confirm('Decline this podcast? Its new episodes will not become press releases.')) decide(button, 'decline', 'Podcast declined');
    });

    document.addEventListener('submit', function (event) {
        if (event.target.closest('[data-hprwc-podcast]')) event.preventDefault();
    });
})();
