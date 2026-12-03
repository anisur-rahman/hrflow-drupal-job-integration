/**
 * @file
 * Job listing enhancements: keep the URL in sync with AJAX filtering so
 * results are bookmarkable and the back button works, and announce result
 * counts to screen readers after each AJAX update.
 */
((Drupal, once) => {
  const serialize = (form) => {
    const params = new URLSearchParams();
    new FormData(form).forEach((value, key) => {
      if (value !== '' && !['form_build_id', 'form_id', 'form_token', 'op'].includes(key)) {
        params.append(key, value);
      }
    });
    return params.toString();
  };

  Drupal.behaviors.hrflowJobSearch = {
    attach(context) {
      once('hrflow-job-search-url', '[data-hrflow-filters] form', context).forEach((form) => {
        form.addEventListener('submit', () => {
          const query = serialize(form);
          const url = `${window.location.pathname}${query ? `?${query}` : ''}`;
          window.history.pushState({ hrflow: true }, '', url);
        });
        form.querySelectorAll('[data-drupal-selector="edit-reset"]').forEach((reset) => {
          reset.addEventListener('click', () => window.history.pushState({ hrflow: true }, '', window.location.pathname));
        });
      });

      once('hrflow-job-search-results', '.hrflow-results-region', context).forEach((region) => {
        const count = region.querySelector('.hrflow-result-count');
        const empty = region.querySelector('.hrflow-empty');
        if (context !== document) {
          // Content replaced by Views AJAX: announce and move focus sensibly.
          Drupal.announce(count ? count.textContent.trim() : (empty ? Drupal.t('No jobs match your search.') : ''));
          const heading = region.querySelector('.hrflow-job-card__title a');
          if (heading && document.activeElement === document.body) {
            heading.focus();
          }
        }
      });
    },
  };

  window.addEventListener('popstate', (event) => {
    if (event.state && event.state.hrflow) {
      window.location.reload();
    }
  });
})(Drupal, once);
