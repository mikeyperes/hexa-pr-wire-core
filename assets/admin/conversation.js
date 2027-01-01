(function () {
    'use strict';
    /* The Conversation box of a release: sends a message and shows the conversation again, in place. */

    /* Sends the typed message of one box and shows how it ended. */
    function send(box, button) {
        var field = box.querySelector('#hprwc-say');
        var editorial = box.querySelector('[data-hprwc-editorial]');
        var status = box.querySelector('[data-hprwc-say-status]');
        var states = window.HexaWpCoreDynamicButton;
        var body = new URLSearchParams({ action: 'hprwc_say', nonce: window.hprwcConversation.nonce, _ajax_nonce: window.hprwcConversation.nonce, post_id: box.dataset.postId, text: field.value, editorial: editorial && editorial.checked ? '1' : '' });
        button.disabled = true;
        status.textContent = '';
        if (states) states.start(button);
        fetch(window.hprwcConversation.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (response) { return response.json(); })
            .then(function (answer) {
                if (!answer || !answer.success) throw new Error((answer && answer.data && answer.data.message) || 'The message was not sent.');
                box.querySelector('[data-hprwc-messages]').innerHTML = answer.data.html;
                field.value = '';
                if (states) states.success(button, 'Message sent');
            })
            .catch(function (error) {
                status.textContent = error.message;
                if (states) states.error(button, null, false);
            })
            .finally(function () { button.disabled = false; });
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest('.hprwc-say');
        if (!button) return;
        event.preventDefault();
        send(button.closest('[data-hprwc-conversation]'), button);
    });
})();
