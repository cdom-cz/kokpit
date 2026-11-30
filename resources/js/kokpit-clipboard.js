/*
 * Kopírovat button of the copy modals (the article export for AI, the task export, the API token), gaps G-18-2.
 *
 * One global function, window.kokpitCopyText(button, messages), that the click expression of the button calls. The
 * button is the clicked element (Alpine $el); messages is an object with the strings copied, failedTitle and
 * failedBody. The function walks up from the button to the first ancestor that contains an element marked
 * [data-kokpit-copy-source] (the read-only preview textarea) and copies the value of that textarea: exactly what the
 * person sees, independent of Livewire state. On success it shows a success notification; on any failure (no
 * Clipboard API, a throw, a rejected write) it selects the text in the textarea, so it can be copied by hand, and
 * shows a warning notification. A click is never a silent no-op, and no exception escapes it.
 *
 * The click expression that calls this function is printed into an HTML attribute, so it must never contain a double
 * quote (HTML does not treat a backslash and a quote as an escape and ends the attribute there). The PHP factory
 * builds the messages as one single-quoted JSON literal, and the script receives them as a plain object.
 *
 * The script only reads the value of the marked textarea and writes it to the clipboard. It never sends, logs or
 * evaluates the text, never writes markup and never reads Livewire state; the notifications carry only the fixed
 * messages it was given.
 */
(function () {
    'use strict'

    var SOURCE_SELECTOR = '[data-kokpit-copy-source]'

    function selectText(source) {
        try {
            source.focus()
            source.select()

            if (typeof source.setSelectionRange === 'function') {
                source.setSelectionRange(0, source.value.length)
            }
        } catch (error) {
            // Selecting is a courtesy; the notification still tells the person what to do.
        }
    }

    function notify(kind, title, body) {
        if (typeof window.FilamentNotification !== 'function') {
            return
        }

        try {
            var notification = new window.FilamentNotification().title(title)

            if (body) {
                notification = notification.body(body)
            }

            notification = kind === 'success' ? notification.success() : notification.warning()
            notification.send()
        } catch (error) {
            // A failing notification must not break the click.
        }
    }

    function findSource(button) {
        var node = button

        while (node && node.querySelector) {
            var source = node.querySelector(SOURCE_SELECTOR)

            if (source) {
                return source
            }

            node = node.parentElement
        }

        return null
    }

    window.kokpitCopyText = function (button, messages) {
        var texts = messages || {}
        var source = null

        try {
            source = findSource(button)
        } catch (error) {
            source = null
        }

        function fail() {
            if (source) {
                selectText(source)
            }

            notify('warning', texts.failedTitle, texts.failedBody)
        }

        if (!source) {
            fail()

            return
        }

        var pending = null

        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
            try {
                pending = navigator.clipboard.writeText(source.value)
            } catch (error) {
                pending = null
            }
        }

        if (!pending || typeof pending.then !== 'function') {
            fail()

            return
        }

        pending.then(
            function () {
                notify('success', texts.copied)
            },
            function () {
                fail()
            },
        )
    }
})()
