/**
 * @file
 * Keyword autocomplete (accessible combobox pattern) for HRFlow search inputs.
 */
((Drupal, once) => {
  const endpoint = '/careers/autocomplete';

  Drupal.behaviors.hrflowAutocomplete = {
    attach(context) {
      once('hrflow-autocomplete', 'input[data-hrflow-autocomplete]', context).forEach((input) => {
        const listId = `${input.id || 'hrflow-kw'}-suggestions`;
        const list = document.createElement('ul');
        list.id = listId;
        list.className = 'hrflow-suggestions usa-list--unstyled';
        list.setAttribute('role', 'listbox');
        list.hidden = true;
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-expanded', 'false');
        input.setAttribute('aria-controls', listId);
        input.insertAdjacentElement('afterend', list);
        let active = -1;
        let timer = null;

        const close = () => {
          list.hidden = true;
          list.innerHTML = '';
          active = -1;
          input.setAttribute('aria-expanded', 'false');
          input.removeAttribute('aria-activedescendant');
        };

        const choose = (value) => {
          input.value = value;
          close();
        };

        const render = (items) => {
          list.innerHTML = '';
          items.forEach((item, index) => {
            const li = document.createElement('li');
            li.id = `${listId}-${index}`;
            li.setAttribute('role', 'option');
            li.className = 'hrflow-suggestions__item';
            li.textContent = item.value;
            const type = document.createElement('span');
            type.className = 'usa-sr-only';
            type.textContent = ` (${item.type})`;
            li.appendChild(type);
            li.addEventListener('mousedown', (event) => {
              event.preventDefault();
              choose(item.value);
            });
            list.appendChild(li);
          });
          list.hidden = items.length === 0;
          input.setAttribute('aria-expanded', items.length ? 'true' : 'false');
          if (items.length) {
            Drupal.announce(Drupal.formatPlural(items.length, '1 suggestion available.', '@count suggestions available.'));
          }
        };

        input.addEventListener('input', () => {
          clearTimeout(timer);
          const q = input.value.trim();
          if (q.length < 2) {
            close();
            return;
          }
          timer = setTimeout(() => {
            fetch(`${endpoint}?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' } })
              .then((response) => (response.ok ? response.json() : []))
              .then(render)
              .catch(close);
          }, 200);
        });

        input.addEventListener('keydown', (event) => {
          const options = list.querySelectorAll('[role="option"]');
          if (list.hidden || !options.length) {
            return;
          }
          if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            active = (active + (event.key === 'ArrowDown' ? 1 : -1) + options.length) % options.length;
            options.forEach((option, i) => option.setAttribute('aria-selected', i === active ? 'true' : 'false'));
            input.setAttribute('aria-activedescendant', options[active].id);
          }
          else if (event.key === 'Enter' && active >= 0) {
            event.preventDefault();
            choose(options[active].firstChild.textContent);
          }
          else if (event.key === 'Escape') {
            close();
          }
        });
        input.addEventListener('blur', () => setTimeout(close, 150));
      });
    },
  };
})(Drupal, once);
