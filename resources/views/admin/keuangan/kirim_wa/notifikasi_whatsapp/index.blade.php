@extends('layouts.admin_new')
@section('style')
    <link rel="stylesheet" href="{{asset('main/libs/select2/select2.css')}}">
    <link rel="stylesheet" href="{{asset('main/libs/datatables-bs5/datatables.bootstrap5.css')}}">
    <link rel="stylesheet" href="{{asset('main/libs/datatables-responsive-bs5/responsive.bootstrap5.css')}}">
    <style>
        #table-siswa { width: 100% !important; table-layout: fixed; }
        #table-siswa th, #table-siswa td { vertical-align: middle; white-space: normal; word-break: break-word; }
        #table-siswa th:nth-child(1), #table-siswa td:nth-child(1) { width: 48px; text-align: center; }
    </style>
@endsection
@section('content')
    <h3 class="page-heading d-flex text-gray-900 fw-bold flex-column justify-content-center my-0">
        {{($dataTitle??($mainTitle??($title??'')))}}
    </h3>
    <ul class="breadcrumb breadcrumb-style2">
        <li class="breadcrumb-item">
            <a href="{{route('admin.index')}}" class="text-hover-primary">Beranda</a>
        </li>
        @if(isset($title))
            <li class="breadcrumb-item">{{$title}}</li>
        @endif
        @if(isset($mainTitle))
            <li class="breadcrumb-item">{{$mainTitle}}</li>
        @endif
        @if(isset($dataTitle) && isset($mainTitle) && $mainTitle != $dataTitle)
            <li class="breadcrumb-item active">{{$dataTitle}}</li>
        @endif
    </ul>

    <form id="create-form">
        @csrf
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0 me-2">{{($dataTitle??$mainTitle)}}</h5>
            </div>
            <div class="card-body">
                <div class="row px-3 mb-2">
                    <ul class="list-group list-group-timeline">
                        <li class="list-group-item list-group-timeline-danger">
                            <strong>Pastikan nomor WhatsApp siswa sudah terisi.</strong>
                        </li>
                        <li class="list-group-item list-group-timeline-danger">
                            <strong>Tombol Kirim membuka WhatsApp Web/App (wa.me), bukan broadcast gateway.</strong>
                        </li>
                    </ul>
                </div>
                <div class="row">
                    <div class="col-lg-6">
                        <div class="mb-5">
                            <label class="required form-label" for="per">Kirim Ke</label>
                            <select class="form-select" id="per" name="per" data-control="select2" required>
                                <option value="id_thn_aka" selected>Angkatan</option>
                                <option value="kelas">Kelas</option>
                                <option value="siswa">Siswa</option>
                            </select>
                        </div>
                        <div class="mb-5">
                            <label class="required form-label" for="id_thn_aka">Angkatan</label>
                            <select class="form-select form-select-sm" id="id_thn_aka" name="id_thn_aka"
                                    data-control="select2" data-placeholder="Pilih Tahun Akademik">
                                @isset($thn_aka)
                                    <option value="all" selected>Semua</option>
                                    @foreach($thn_aka as $item)
                                        <option value="{{$item->thn_aka}}">{{$item->thn_aka}}</option>
                                    @endforeach
                                @else
                                    <option>data kosong</option>
                                @endisset
                            </select>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="mb-5">
                            <label class="form-label" for="kelas">Kelas</label>
                            <div class="row g-2">
                                <div class="col">
                                    <select class="form-select" id="unit" name="unit" data-control="select2"
                                            data-placeholder="Pilih Unit">
                                        <option></option>
                                        <option value="Semua">Semua</option>
                                        @isset($kelas)
                                            @foreach ($kelas as $k)
                                                <option value="{{$k->jenjang}}-{{$k->unit}}">{{$k->jenjang}} {{$k->unit}}</option>
                                            @endforeach
                                        @endisset
                                    </select>
                                </div>
                                <div class="col">
                                    <select class="form-select" id="index-kelas" name="kelas" data-control="select2"
                                            data-placeholder="Pilih Kelas" disabled>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="mb-5">
                            <label class="form-label" for="cari_siswa">Nis / Nama</label>
                            <input class="form-control" id="cari_siswa" name="cari_siswa" placeholder="Nis / Nama">
                        </div>
                    </div>
                </div>
            </div>
            <div class="card-footer border-0 pt-0">
                <div class="d-flex justify-content-end gap-4">
                    <button type="button" class="btn btn-primary button_cari_cari">
                        <span class="ri-search-line me-2"></span>Cari
                    </button>
                </div>
            </div>
            <div class="card-body mb-0 pb-0 d-none card-siswa-title">
                <h6 class="card-title mb-0">Data Siswa *(Silahkan pilih siswa)</h6>
            </div>
            <div class="card-body pt-3 card-siswa d-none">
                <div class="table-responsive">
                    <table class="table table-sm table-bordered table-hover align-middle mb-0" id="table-siswa" style="width:100%">
                        <thead class="table-light">
                        <tr>
                            <th></th>
                            <th>NIS</th>
                            <th>NAMA</th>
                            <th>UNIT</th>
                            <th>KELAS</th>
                            <th>ANGKATAN</th>
                            <th>NOMOR WHATSAPP</th>
                        </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
            <div class="card-body">
                <div class="mb-5">
                    <label class="required form-label" for="pesan">Pesan</label>
                    <textarea class="form-control" name="pesan" id="pesan" cols="30" rows="5"
                              placeholder="Tuliskan pesan anda" required></textarea>
                </div>
            </div>
            <div class="card-footer border-0 pt-0">
                <div class="d-flex justify-content-end gap-4">
                    <button type="submit" class="btn btn-success">
                        <span class="ri-whatsapp-line me-2"></span>Kirim
                    </button>
                </div>
            </div>
        </div>
    </form>
@endsection

@section('script')
    <script src="{{asset('main/libs/select2/select2.js')}}"></script>
    <script src="{{asset('main/libs/datatables-bs5/datatables-bootstrap5.js')}}"></script>
    <script>
        const select2 = $(`[data-control='select2']`);
        const csrfToken = $('meta[name="csrf-token"]').attr('content');
        const createForm = $('#create-form');
        let cardSiswa = $('.card-siswa');
        let cardSiswaTitle = $('.card-siswa-title');
        let tableSiswa;

        async function openWaLinks(items) {
            for (let i = 0; i < items.length; i++) {
                const url = items[i]?.wa_url;
                if (!url) continue;
                window.open(url, '_blank');
                if (i < items.length - 1) {
                    await new Promise(resolve => setTimeout(resolve, 700));
                }
            }
        }

        function refreshDataTable(newData = []) {
            tableSiswa.rows().deselect();
            tableSiswa.clear();
            tableSiswa.rows.add(newData);
            tableSiswa.draw();
        }

        function getSiswa(Per, Angkatan, Kelas, unit, siswa = null) {
            $.ajax({
                url: '{{route('admin.keuangan.kirim-wa.notif-wa.get-siswa')}}',
                type: 'get',
                data: {per: Per, angkatan: Angkatan, kelas: Kelas, unit: unit, cari_siswa: siswa},
                headers: {'X-CSRF-TOKEN': csrfToken},
            }).done(function (response) {
                refreshDataTable(response.data || []);
            }).fail(function () {
                errorAlert('Gagal mendapat data siswa');
            });
        }

        document.addEventListener('DOMContentLoaded', function () {
            if (select2.length) {
                select2.each(function () {
                    let $this = $(this);
                    $this.wrap('<div class="position-relative"></div>').select2({
                        placeholder: $this.data('placeholder') || 'Pilih',
                        dropdownParent: $this.parent(),
                        allowClear: true,
                    });
                });
            }

            $('#unit').on('change', function () {
                const selectedValue = $(this).val();
                if (selectedValue && selectedValue !== 'Semua') {
                    const [jenjang, unit] = selectedValue.split('-');
                    $.ajax({
                        url: '{{route('admin.keuangan.kirim-wa.notif-wa.get-kelas')}}',
                        type: 'POST',
                        data: {jenjang, unit},
                        headers: {'X-CSRF-TOKEN': csrfToken},
                        success: function (response) {
                            $('#index-kelas').empty().append('<option value=""></option>');
                            (response || []).forEach(function (kelas) {
                                $('#index-kelas').append(`<option value="${kelas.kelas}">${kelas.kelas}</option>`);
                            });
                            $('#index-kelas').prop('disabled', false).trigger('change');
                        }
                    });
                } else {
                    $('#index-kelas').empty().append('<option value=""></option>').prop('disabled', true).trigger('change');
                }
            });

            tableSiswa = $('#table-siswa').DataTable({
                columns: [
                    {data: 'nis', orderable: false, searchable: false, className: 'text-center'},
                    {data: 'nis'},
                    {data: 'nama'},
                    {data: 'unit'},
                    {data: 'kelas'},
                    {data: 'thn_aka'},
                    {data: 'nowa'},
                ],
                columnDefs: [{
                    targets: 0,
                    orderable: false,
                    searchable: false,
                    render: function (data) {
                        return `<input type="checkbox" class="form-check-input" name="siswa[]" value="${data}">`;
                    },
                    checkboxes: {
                        selectRow: true,
                        selectAllRender: '<input type="checkbox" class="form-check-input">'
                    },
                }],
                language: {url: 'https://cdn.datatables.net/plug-ins/2.0.6/i18n/id.json'},
                autoWidth: false,
                paging: true,
                serverSide: false,
                searching: false,
                pageLength: 50,
                lengthMenu: [10, 25, 50, 100],
                order: [[1, 'asc']],
                select: {style: 'multi'},
            });

            $(createForm).on('change', '#per', function () {
                if ($(this).val() === 'id_thn_aka') {
                    cardSiswa.addClass('d-none');
                    cardSiswaTitle.addClass('d-none');
                } else {
                    cardSiswa.removeClass('d-none');
                    cardSiswaTitle.removeClass('d-none');
                }
            });

            $(createForm).on('click', '.button_cari_cari', function (e) {
                const per = $('#per').val();
                const kelas = $('#index-kelas').val();
                const angkatan = $('#id_thn_aka').val();
                const unit = $('#unit').val();
                const cariSiswa = $('#cari_siswa').val();

                if (per === 'kelas' && !kelas) {
                    e.preventDefault();
                    warningAlert('Silahkan isi filter kelas terlebih dahulu');
                    return;
                }
                if (per === 'siswa' && !cariSiswa) {
                    e.preventDefault();
                    warningAlert('Silahkan isi NIS / Nama terlebih dahulu');
                    return;
                }

                refreshDataTable();
                if (per === 'siswa' || per === 'kelas') {
                    cardSiswa.removeClass('d-none');
                    cardSiswaTitle.removeClass('d-none');
                    getSiswa(per, angkatan, kelas, unit, cariSiswa);
                }
            });

            $(createForm).on('submit', function (e) {
                e.preventDefault();
                loadingAlert('Menyiapkan pesan WhatsApp...');
                $.ajax({
                    url: '{{route('admin.keuangan.kirim-wa.notif-wa.send-wa')}}',
                    type: 'POST',
                    data: $(this).serialize(),
                    headers: {'X-CSRF-TOKEN': csrfToken},
                }).done(async function (responses) {
                    successAlert(responses.message || 'Siap dikirim');
                    const items = responses.items || [];
                    if (items.length) {
                        await openWaLinks(items);
                    }
                }).fail(function (xhr) {
                    errorAlert(xhr.responseJSON?.message || 'Gagal menyiapkan pesan WA');
                });
            });
        });
    </script>
@endsection
