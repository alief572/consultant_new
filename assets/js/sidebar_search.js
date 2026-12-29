function sidebarMenuMatches(path, keyword) {
    path = path.toLowerCase();
    return keyword.toLowerCase().split(/\s+/).every(function (word) {
        return path.indexOf(word) !== -1;
    });
}

(function () {
    var input = document.getElementById('sidebar-search');
    var empty = document.getElementById('sidebar-search-empty');
    var menu = document.querySelector('.sidebar-menu');

    input.addEventListener('input', function () {
        var keyword = input.value.trim();
        var found = false;

        menu.classList.toggle('menu-searching', keyword !== '');
        menu.querySelectorAll('.menu-match').forEach(function (li) {
            li.classList.remove('menu-match');
        });

        if (keyword !== '') {
            menu.querySelectorAll('li > a').forEach(function (link) {
                if (link.nextElementSibling) return; // judul grup, bukan menu

                var items = $(link).parentsUntil(menu, 'li');
                if (sidebarMenuMatches(items.children('a').text(), keyword)) {
                    items.addClass('menu-match');
                    found = true;
                }
            });
        }

        empty.textContent = keyword !== '' && !found ? 'Menu tidak ditemukan' : '';
    });

    // Tahan klik judul grup saat mencari, supaya AdminLTE tidak mengubah status buka/tutup aslinya.
    menu.addEventListener('click', function (event) {
        var link = event.target.closest('a');
        if (link && link.nextElementSibling && menu.classList.contains('menu-searching')
            && !document.body.classList.contains('sidebar-collapse')) {
            event.preventDefault();
            event.stopPropagation();
        }
    });
})();
