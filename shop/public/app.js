// The shop works without JavaScript. This only saves the customer a reload.
const order = document.querySelector('[data-order-status]');

if (order && !['COMPLETED', 'EXPIRED'].includes(order.dataset.orderStatus)) {
  setInterval(async () => {
    if (document.hidden) return;
    try {
      const response = await fetch(order.dataset.statusUrl, { headers: { Accept: 'application/json' } });
      if (response.ok && (await response.json()).status !== order.dataset.orderStatus) location.reload();
    } catch {
      // Offline for a moment: the next round tries again.
    }
  }, 4000);
}

for (const form of document.querySelectorAll('form[data-once]')) {
  form.addEventListener('submit', () => { form.querySelector('button').disabled = true; });
}

// Plus and minus around the quantity. Without this it stays a plain number field.
for (const input of document.querySelectorAll('input[data-stepper]')) {
  const box = document.createElement('span');
  box.className = 'stepper';
  input.replaceWith(box);
  const step = (sign, label, move) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.textContent = sign;
    button.setAttribute('aria-label', label);
    button.addEventListener('click', () => {
      input[move]();
      // In the cart the number is a request to change it, so there is nothing else to press.
      if ('submit' in input.dataset) input.form.requestSubmit();
    });
    return button;
  };
  box.append(step('−', 'One less', 'stepDown'), input, step('+', 'One more', 'stepUp'));
}

// Shows how a postcode looks in the chosen country. The server checks it in any case.
for (const country of document.querySelectorAll('select[data-postcode-hint]')) {
  const show = () => {
    document.getElementById(country.dataset.postcodeHint).textContent = `Example: ${country.selectedOptions[0].dataset.example}`;
  };
  country.addEventListener('change', show);
  show();
}
