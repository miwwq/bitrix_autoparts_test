(function () {
    function initSliders() {
        var sliders = document.querySelectorAll('[data-ap-slider]');
        Array.prototype.forEach.call(sliders, function (slider) {
            var images = slider.querySelectorAll('.ap-slider-main img');
            var buttons = slider.querySelectorAll('.ap-thumbs button');

            Array.prototype.forEach.call(buttons, function (button) {
                button.addEventListener('click', function () {
                    var index = Number(button.getAttribute('data-index'));
                    Array.prototype.forEach.call(images, function (image, imageIndex) {
                        image.classList.toggle('is-active', imageIndex === index);
                    });
                    Array.prototype.forEach.call(buttons, function (item, itemIndex) {
                        item.classList.toggle('is-active', itemIndex === index);
                    });
                });
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initSliders);
    } else {
        initSliders();
    }
})();
