// Empêche d'envoyer deux fois le même formulaire, par exemple avec un double clic.
// Ce script améliore la page : sans lui, le formulaire fonctionne quand même.

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (form.dataset.submitted) {
        event.preventDefault();

        return;
    }

    form.dataset.submitted = 'true';
    // aria-disabled plutôt que disabled : le bouton garde le focus du clavier.
    event.submitter?.setAttribute('aria-disabled', 'true');
});

// Le bouton « Précédent » peut rendre la page telle qu'elle était : on rouvre ses formulaires.
window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-submitted]').forEach((form) => {
        delete form.dataset.submitted;
        form.querySelectorAll('[aria-disabled]').forEach((button) => button.removeAttribute('aria-disabled'));
    });
});
