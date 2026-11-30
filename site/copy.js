document.querySelectorAll('pre[data-copy]').forEach(function (pre) {
  var b = document.createElement('button');
  b.className = 'btn quiet copy'; b.type = 'button'; b.textContent = 'Copy';
  b.addEventListener('click', function () {
    navigator.clipboard.writeText(pre.querySelector('code').innerText).then(function () {
      b.textContent = 'Copied'; setTimeout(function () { b.textContent = 'Copy'; }, 1500);
    });
  });
  pre.appendChild(b);
});
