const products = [
  {id:1,name:'The Midnight Library',category:'books',price:14.99,image:'midnight.svg',photo:'photo-1544947950-fa07a98d237f',description:'A moving novel about the choices that shape a life.'},
  {id:2,name:'Creative Thinking',category:'books',price:18.50,image:'creative.svg',photo:'photo-1512820790803-83ca734da794',description:'Practical ideas for creative minds and imaginative teams.'},
  {id:3,name:'Classic Fountain Pen',category:'stationery',price:22,image:'pen.svg',photo:'photo-1585336261022-680e295ce3fe',description:'A smooth writing pen with a timeless design.'},
  {id:4,name:'Leather Journal',category:'stationery',price:16.75,image:'journal.svg',photo:'photo-1531346680769-a1d9d7ba0e3a',description:'A refillable journal for notes, sketches, and plans.'},
  {id:5,name:'Wooden Desk Tray',category:'desk',price:27.99,image:'tray.svg',photo:'photo-1499955085172-3c7e7e30e50a',description:'A warm, organized home for your daily essentials.'},
  {id:6,name:'Architecture Notebook',category:'stationery',price:12.50,image:'notebook.svg',photo:'photo-1503694978374-8a2fa686963a',description:'Graph paper notebook for diagrams and bright ideas.'},
];
let activeFilter = 'all';
let basket = JSON.parse(localStorage.getItem('kingduke-basket') || '[]');
const productsRoot = document.querySelector('#products');
const toast = document.querySelector('#toast');
document.querySelector('#remote-film').addEventListener('error', () => {
  const player = document.querySelector('#store-film');
  if (!player.dataset.fallback) {
    player.dataset.fallback = 'true';
    player.src = 'assets/store-film.mp4';
    player.load();
  }
});

function renderProducts() {
  const query = document.querySelector('#search').value.trim().toLowerCase();
  const visible = products.filter((p) => (activeFilter === 'all' || p.category === activeFilter) &&
    `${p.name} ${p.description} ${p.category}`.toLowerCase().includes(query));
  productsRoot.innerHTML = visible.length ? visible.map((p) => `
    <article class="card">
      <a class="product-image" href="#shop" aria-label="${p.name}"><img src="https://images.unsplash.com/${p.photo}?auto=format&fit=crop&w=900&q=85" onerror="this.onerror=null;this.src='assets/images/${p.image}'" alt="${p.name}"></a>
      <div class="product-meta"><div><p>${p.category === 'desk' ? 'Desk accessories' : p.category}</p><h3>${p.name}</h3></div><strong>$${p.price.toFixed(2)}</strong></div>
      <p>${p.description}</p><button class="add-button" data-add="${p.id}">Add to basket</button>
    </article>`).join('') : '<p class="empty">No products match your search.</p>';
}

function updateBasket() {
  localStorage.setItem('kingduke-basket', JSON.stringify(basket));
  document.querySelector('#basket-count').textContent = basket.reduce((sum, item) => sum + item.quantity, 0);
  const root = document.querySelector('#basket-items');
  if (!basket.length) {
    root.innerHTML = '<p class="empty">Your basket is empty.</p>';
  } else {
    root.innerHTML = basket.map((item) => `<div class="basket-row"><span>${item.name} × ${item.quantity}</span><strong>$${(item.price * item.quantity).toFixed(2)}</strong><button data-remove="${item.id}">Remove</button></div>`).join('');
  }
  document.querySelector('#basket-total').textContent = '$' + basket.reduce((sum, item) => sum + item.price * item.quantity, 0).toFixed(2);
}

function showToast(message) {
  toast.textContent = message;
  toast.classList.add('show');
  window.setTimeout(() => toast.classList.remove('show'), 2200);
}

document.addEventListener('click', (event) => {
  const filter = event.target.closest('[data-filter]');
  if (filter) {
    activeFilter = filter.dataset.filter;
    document.querySelectorAll('.filter').forEach((button) => button.classList.toggle('active', button.dataset.filter === activeFilter));
    renderProducts();
  }
  const add = event.target.closest('[data-add]');
  if (add) {
    const product = products.find((p) => p.id === Number(add.dataset.add));
    const existing = basket.find((item) => item.id === product.id);
    if (existing) existing.quantity += 1;
    else basket.push({...product, quantity:1});
    updateBasket();
    showToast('Added to your basket');
  }
  const remove = event.target.closest('[data-remove]');
  if (remove) {
    basket = basket.filter((item) => item.id !== Number(remove.dataset.remove));
    updateBasket();
  }
});

document.querySelector('#search').addEventListener('input', renderProducts);
document.querySelector('[data-basket]').addEventListener('click', () => document.querySelector('#basket-dialog').showModal());
document.querySelector('[data-close]').addEventListener('click', () => document.querySelector('#basket-dialog').close());
document.querySelector('[data-account]').addEventListener('click', () => showToast('Customer accounts are enabled when the store backend is connected.'));
document.querySelector('[data-checkout]').addEventListener('click', () => showToast('Checkout will be enabled when the store backend is connected.'));
renderProducts();
updateBasket();
