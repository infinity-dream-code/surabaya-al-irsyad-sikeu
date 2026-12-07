@extends('layouts.admin_new')
@section('style')
    <link rel="stylesheet" href="{{asset('main/libs/select2/select2.css')}}">
    <link rel="stylesheet" href="{{asset('main/libs/datatables-bs5/datatables.bootstrap5.css')}}">
    <link rel="stylesheet" href="{{asset('main/libs/datatables-responsive-bs5/responsive.bootstrap5.css')}}">
    <link rel="stylesheet" href="{{asset('main/libs/datatables-select-bs5/select.bootstrap5.css')}}">
    <link rel="stylesheet" href="{{asset('main/libs/datatables-checkboxes-jquery/datatables.checkboxes.css')}}">
    <style>
        table.dataTable tr.selected {
            border-top: 2px solid var(--bs-primary);
            border-bottom: 2px solid var(--bs-primary);
            border-left: none;
            border-right: none;
        }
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

    <div class="card">
        <form id="filterForm">
            @csrf
            <div class="card-header">
                <h5 class="mb-0 me-2">{{($dataTitle??$mainTitle)}}</h5>
            </div>
            <div class="card-body">
                <div class="row px-3 mb-2">
                    <ul class="list-group list-group-timeline">
                        <li class="list-group-item list-group-timeline-danger">
                            <strong>Pastikan sudah melengkapi data nomor WhatsApp siswa!!</strong>
                        </li>
                        <li class="list-group-item list-group-timeline-danger">
                            <strong>Siswa tanpa nomor WhatsApp tidak dapat menerima pesan.</strong>
                        </li>
                        <li class="list-group-item list-group-timeline-danger">
                            <strong>Tombol Kirim membuka WhatsApp (wa.me), bukan broadcast gateway.</strong>
                        </li>
                    </ul>
                </div>
                <fieldset class="form-fieldset">
                    <div class="row">
                        <h5>Kirim Berdasarkan</h5>
                        <div class="col-lg-6">
                            <div class="mb-5">
                                <label class="form-label" for="cari_siswa">Nis / Nama</label>
                                <input class="form-control" id="cari_siswa" name="filter[cari_siswa]" placeholder="Nis / Nama">
                            </div>
                            <div class="mb-5">
                                <label class="form-label" for="kelas">Kelas</label>
                                <div class="row g-2">
                                    <div class="col">
                                        <select class="form-select" id="unit" name="unit" data-control="select2"
                                                data-placeholder="Pilih Unit">
                                            <option></option>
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
                        </div>
                        <div class="col-lg-6">
                            <div class="mb-5">
                                <label class="form-label" for="tahun_akademik">Tahun Akademik</label>
                                <select class="form-select" id="tahun_akademik" name="filter[tahun_akademik]"
                                        data-control="select2" data-placeholder="Pilih Tahun Akademik">
                                    <option value="all">Semua</option>
                                    @isset($thn_aka)
                                        @foreach($thn_aka as $item)
                                            <option value="{{$item->thn_aka}}">{{$item->thn_aka}}</option>
                                        @endforeach
                                    @endisset
                                </select>
                            </div>
                            <div class="mb-5">
                                <label class="form-label" for="status_tagihan">Status</label>
                                <select class="form-select" id="status_tagihan" name="status_tagihan"
                                        data-control="select2">
                                    <option value="1">Semua Tagihan</option>
                                    <option value="2">Hanya Tagihan Dengan Urutan Terkecil</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="d-flex justify-content-end gap-4">
                        <button type="reset" class="btn btn-outline-secondary">
                            <span class="ri-reset-left-line me-2"></span>Reset
                        </button>
                        <button type="submit" class="btn btn-outline-primary">
                            <span class="ri-search-line me-2"></span>Cari
                        </button>
                    </div>
                </fieldset>
            </div>
            <div class="card-datatable table-responsive text-nowrap">
                <table class="table table-sm table-bordered table-hover" id="main_table">
                    <thead class="table-light"></thead>
                    <tbody></tbody>
                </table>
            </div>
            <div class="card-footer border-0 pt-0">
                <div class="d-flex justify-content-end gap-4">
                    <button type="button" class="btn btn-success" id="btn-kirim-wa">
                        <span class="ri-whatsapp-line me-2"></span>Kirim
                    </button>
                </div>
            </div>
        </form>
    </div>
@endsection

@section('script')
    <script src="{{asset('main/libs/datatables-bs5/datatables-bootstrap5.js')}}"></script>
    <script src="{{asset('js/datatableCustom/Datatable-0-4.min.js')}}"></script>
    <script src="{{asset('main/libs/select2/select2.js')}}"></script>
    <script>
        const select2 = $(`[data-control='select2']`);
        const csrfToken = $('meta[name="csrf-token"]').attr('content');
        let selectedRows = {};

        let dtOptions = {
            tableId: 'main_table',
            formId: 'filterForm',
            columnUrl: '{{($columnsUrl??null)}}',
            dataUrl: '{{($datasUrl??null)}}',
            dataColumns: [],
            thead: true,
            tfoot: false,
            scrollX: true,
            paging: true,
            searching: true,
            select: 'multi',
            pageLength: 25,
            lengthMenu: [10, 25, 50, 75, 100],
        };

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

        function sendWhatsapp() {
            if (!selectedRows || Object.keys(selectedRows).length === 0) {
                warningAlert('Pilih minimal satu tagihan');
                return;
            }
            loadingAlert('Menyiapkan pesan WhatsApp...');
            $.ajax({
                url: '{{route('admin.keuangan.kirim-wa.notif-wa-tagihan.send-wa')}}',
                type: 'POST',
                data: {tagihan: selectedRows},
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
                        url: '{{route('admin.keuangan.kirim-wa.notif-wa-tagihan.get-kelas')}}',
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

            $('#btn-kirim-wa').on('click', sendWhatsapp);

            if (dtOptions.dataUrl && dtOptions.columnUrl) {
                getDT(dtOptions);
                const bindSelect = () => {
                    const idTable = $(`#${dtOptions.tableId}`);
                    const dt = DT?.[dtOptions.tableId];
                    if (!dt) {
                        setTimeout(bindSelect, 250);
                        return;
                    }

                    idTable.on('select.dt', function (e, api, type, indexes) {
                        api.rows(indexes).data().toArray().forEach(row => {
                            const custId = row.CUSTID;
                            const aa = row.AA ?? row.id;
                            if (!custId || !aa) return;
                            if (!selectedRows[custId]) selectedRows[custId] = [];
                            if (!selectedRows[custId].includes(aa)) selectedRows[custId].push(aa);
                        });
                    });

                    idTable.on('deselect.dt', function (e, api, type, indexes) {
                        api.rows(indexes).data().toArray().forEach(row => {
                            const custId = row.CUSTID;
                            const aa = row.AA ?? row.id;
                            if (!selectedRows[custId]) return;
                            selectedRows[custId] = selectedRows[custId].filter(id => String(id) !== String(aa));
                            if (selectedRows[custId].length === 0) delete selectedRows[custId];
                        });
                    });
                };
                bindSelect();

                const filterForm = $(`#${dtOptions.formId}`);
                filterForm.on('submit', function (e) {
                    e.preventDefault();
                    selectedRows = {};
                    dataReFilter(dtOptions.tableId);
                });
                filterForm.on('reset', function () {
                    setTimeout(function () {
                        selectedRows = {};
                        dataReFilter(dtOptions.tableId);
                        select2.filter(`#${dtOptions.formId} [data-control='select2']`).each(function () {
                            $(this).val(null).trigger('change');
                        });
                    }, 0);
                });
            }
        });
    </script>
@endsection
