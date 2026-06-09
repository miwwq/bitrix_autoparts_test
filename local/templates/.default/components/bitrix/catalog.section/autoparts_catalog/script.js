(function () {
    function initAutopartsFilter() {
        var form = document.getElementById('autoparts-filter');
        var results = document.getElementById('autoparts-results');
        var status = document.getElementById('autoparts-status');

        if (!form || !results) {
            return;
        }

        form.addEventListener('submit', function (event) {
            event.preventDefault();

            var params = new URLSearchParams(new FormData(form));
            var url = '/autoparts/ajax.php?' + params.toString();

            results.classList.add('is-loading');
            fetch(url, {headers: {'X-Requested-With': 'XMLHttpRequest'}})
                .then(function (response) {
                    return response.text();
                })
                .then(function (html) {
                    results.innerHTML = html;
                    var count = results.querySelectorAll('.ap-card').length;
                    if (status) {
                        status.textContent = count + ' позиций';
                    }
                    window.history.replaceState(null, '', '/autoparts/?' + params.toString());
                })
                .catch(function () {
                    results.innerHTML = '<div class="ap-empty">Не удалось обновить список. Попробуйте еще раз.</div>';
                })
                .finally(function () {
                    results.classList.remove('is-loading');
                });
        });

        Array.prototype.forEach.call(form.elements, function (field) {
            if (field.tagName === 'SELECT' || field.type === 'checkbox') {
                field.addEventListener('change', function () {
                    form.dispatchEvent(new Event('submit', {cancelable: true}));
                });
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAutopartsFilter);
    } else {
        initAutopartsFilter();
    }
})();
