/* The catalogue's live search. Without scripts the form still searches on submit. */
(function () {
  var form = document.querySelector('.gs-store-search');
  if (!form) return;
  var input = form.querySelector('input[type=search]');
  var box = form.querySelector('.gs-store-results');
  var url = form.getAttribute('data-store');
  var timer = 0;
  var latest = 0;

  function money(prices) {
    var minor = Math.pow(10, prices.currency_minor_unit || 0);
    return (prices.currency_prefix || '') + (Number(prices.price) / minor).toFixed(prices.currency_minor_unit || 0) + (prices.currency_suffix || '');
  }

  function row(product) {
    var a = document.createElement('a');
    a.className = 'gs-store-result';
    a.href = product.permalink;
    var pic = product.images && product.images[0];
    if (pic) {
      var img = document.createElement('img');
      img.src = pic.thumbnail || pic.src;
      img.alt = '';
      img.loading = 'lazy';
      a.appendChild(img);
    }
    var words = document.createElement('div');
    var name = document.createElement('b');
    var parsed = new DOMParser().parseFromString(product.name, 'text/html');
    name.textContent = parsed.body.textContent;
    var price = document.createElement('span');
    price.textContent = money(product.prices);
    words.appendChild(name);
    words.appendChild(price);
    a.appendChild(words);
    return a;
  }

  function search() {
    var term = input.value.trim();
    var mine = ++latest;
    if (term.length < 2) { box.hidden = true; return; }
    fetch(url + '?per_page=6&search=' + encodeURIComponent(term), { credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : []; })
      .then(function (products) {
        if (mine !== latest) return;
        box.textContent = '';
        if (products.length) products.forEach(function (p) { box.appendChild(row(p)); });
        else {
          var none = document.createElement('p');
          none.className = 'gs-store-none';
          none.textContent = 'No products match that yet.';
          box.appendChild(none);
        }
        box.hidden = false;
      })
      .catch(function () { box.hidden = true; });
  }

  input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(search, 220); });
  document.addEventListener('click', function (e) { if (!form.contains(e.target)) box.hidden = true; });
  input.addEventListener('keydown', function (e) { if (e.key === 'Escape') box.hidden = true; });
})();
