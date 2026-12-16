const dialog = document.querySelector('#product-dialog');

document.querySelector('[data-open-product]')?.addEventListener('click', () => {
  document.querySelector('#product-dialog-title').textContent = 'Add product';
  document.querySelector('#product-id').value = '0';
  ['name','category','price','stock','description','image','status'].forEach((field) => {
    const input = document.querySelector('#product-' + field);
    if (input) input.value = '';
  });
  dialog?.showModal();
});

document.querySelectorAll('.edit-product').forEach((button) => {
  button.addEventListener('click', () => {
    const product = JSON.parse(button.dataset.product);
    document.querySelector('#product-dialog-title').textContent = 'Edit product';
    document.querySelector('#product-id').value = product.id;
    document.querySelector('#product-name').value = product.name;
    document.querySelector('#product-category').value = product.category;
    document.querySelector('#product-price').value = product.price;
    document.querySelector('#product-stock').value = product.stock;
    document.querySelector('#product-description').value = product.description;
    document.querySelector('#product-image').value = product.image_url;
    document.querySelector('#product-status').value = product.status;
    dialog?.showModal();
  });
});
