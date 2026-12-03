/**
 * @file
 * Copy-to-clipboard for job share links, with an accessible announcement.
 */
((Drupal, once) => {
  Drupal.behaviors.hrflowShare = {
    attach(context) {
      once('hrflow-share', '[data-hrflow-copy]', context).forEach((button) => {
        button.addEventListener('click', async () => {
          const url = button.getAttribute('data-hrflow-copy');
          try {
            await navigator.clipboard.writeText(url);
            Drupal.announce(Drupal.t('Link copied to clipboard.'));
            button.textContent = Drupal.t('Link copied');
          }
          catch (e) {
            window.prompt(Drupal.t('Copy this link:'), url);
          }
        });
      });
    },
  };
})(Drupal, once);
