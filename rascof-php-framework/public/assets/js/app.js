// Confirmation avant les actions destructrices : <form data-confirm="Êtes-vous sûr ?">
document.addEventListener('submit', function (event) {
  var message = event.target.getAttribute('data-confirm');
  if (message && !window.confirm(message)) {
    event.preventDefault();
  }
});
