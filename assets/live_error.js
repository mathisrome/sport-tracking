/**
 * A Live Component request refused by the server (a page left open across a deployment, a record deleted
 * meanwhile, a server error) opens the `live-error` dialog (layout/_live_error.html.twig), which offers to
 * reload the page. By default, Live shows the whole error page in a frame over the page.
 *
 * A module imported before Stimulus starts, not a controller: `live:connect` is sent as soon as `live` is
 * registered, before a controller of ours could listen.
 */
document.addEventListener('live:connect', ({ detail }) => detail.component.on('response:error', showError));

function showError(response, controls) {
    const dialog = document.getElementById('alert-dialog-live-error');
    if (!dialog) {
        return;
    }
    controls.displayError = false;
    dialog.querySelector('[data-live-error-reload]').onclick = () => window.location.reload();
    if (!dialog.open) {
        dialog.showModal();
    }
}
