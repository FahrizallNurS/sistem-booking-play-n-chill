<script>
    // Tabel dan modal Detail selalu berganti bersama pada setiap halaman.
    let pendingPageRequest = null;

    $(document).on('click', '#pagination-links a', function (event) {
        event.preventDefault();
        if ($(this).hasClass('disabled')) return;

        const url = $(this).attr('href');
        if (!url || url === '#') return;

        if (pendingPageRequest) pendingPageRequest.abort();
        const currentRequest = $.get(url);
        pendingPageRequest = currentRequest;
        currentRequest.done(function (response) {
                if (!response || typeof response.html !== 'string' || typeof response.modals !== 'string') {
                    window.location.assign(url);
                    return;
                }
                $('#table-body').html(response.html);
                $('#pagination-links').html(response.pagination);
                $('#pagination-info').text(response.info);
                $('#report-modals').html(response.modals);
            })
            .fail(function (xhr, status) {
                if (status !== 'abort') window.location.assign(url);
            })
            .always(function () {
                if (pendingPageRequest === currentRequest) pendingPageRequest = null;
            });
    });
</script>
