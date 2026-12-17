@extends('layouts.admin_new')
@section('style')
    <link rel="stylesheet" href="{{ asset('main/libs/datatables-bs5/datatables.bootstrap5.css') }}">
    <link rel="stylesheet" href="{{ asset('main/libs/datatables-responsive-bs5/responsive.bootstrap5.css') }}">
    <link rel="stylesheet" href="{{ asset('main/libs/select2/select2.css') }}">
    <link rel="stylesheet" href="{{ asset('main/libs/select2/select2-bootstrap.css') }}">
    <link rel="stylesheet" href="{{ asset('main/libs/bootstrap-datepicker/bootstrap-datepicker.css') }}">
@endsection

@section('content')
    <h3 class="page-heading d-flex text-gray-900 fw-bold flex-column justify-content-center my-0">
        {{ $dataTitle ?? ($mainTitle ?? ($title ?? '')) }}
    </h3>
    <ul class="breadcrumb breadcrumb-style2">
        <li class="breadcrumb-item">
            <a href="{{ route('admin.index') }}" class="text-hover-primary">Beranda</a>
        </li>
        @isset($title)
            <li class="breadcrumb-item">{{ $title }}</li>
        @endisset
        @isset($mainTitle)
            <li class="breadcrumb-item">{{ $mainTitle }}</li>
        @endisset
        @if(isset($dataTitle) && isset($mainTitle) && $mainTitle != $dataTitle)
            <li class="breadcrumb-item active">{{ $dataTitle }}</li>
        @endif
    </ul>

    <div class="card">
        <div class="card-header">
            <h5 class="mb-0">{{ $dataTitle ?? $mainTitle }}</h5>
        </div>
        <div class="card-body">
            <form id="filter-form">
                <fieldset class="form-fieldset">
                    <div class="row">
                        <div class="col-lg-6">
                            <div class="mb-4">
                                <label class="form-label" for="mode_tanggal">Mode Tanggal</label>
                                <select class="form-select" id="mode_tanggal" name="filter[mode_tanggal]"
                                        data-control="select2" data-placeholder="Pilih mode tanggal">
                                    <option value="tunggal" selected>Tanggal tunggal (sampai tanggal)</option>
                                    <option value="range">Range tanggal (dari – sampai)</option>
                                </select>
                            </div>
                            <div class="mb-4" id="wrap-dari-tanggal" style="display:none;">
                                <label class="form-label" for="dari_tanggal">Dari Tanggal</label>
                                <input type="text" id="dari_tanggal" name="filter[dari_tanggal]"
                                       class="form-control" placeholder="dd-mm-yyyy" autocomplete="off">
                            </div>
                            <div class="mb-4">
                                <label class="form-label" for="sampai_tanggal">
                                    Sampai Tanggal <span class="text-danger">*</span>
                                </label>
                                <input type="text" id="sampai_tanggal" name="filter[sampai_tanggal]"
                                       class="form-control" placeholder="dd-mm-yyyy" autocomplete="off"
                                       value="{{ now()->format('d-m-Y') }}">
                                <small class="text-muted" id="tanggal-help">
                                    Mode tunggal: semua tunggakan sampai tanggal ini.
                                </small>
                            </div>
                            <div class="mb-4">
                                <label class="form-label" for="tahun_akademik">Tahun Pelajaran</label>
                                <select class="form-select" id="tahun_akademik" name="filter[tahun_akademik]"
                                        data-control="select2" data-placeholder="Pilih Tahun Pelajaran">
                                    <option value="all">Semua</option>
                                    @isset($thn_aka)
                                        @foreach($thn_aka as $item)
                                            <option value="{{ $item->thn_aka }}">{{ $item->thn_aka }}</option>
                                        @endforeach
                                    @endisset
                                </select>
                            </div>
                            <div class="mb-4">
                                <label class="form-label" for="post">Nama Tagihan</label>
                                <select class="form-select" id="post" name="filter[post][]" multiple
                                        data-control="select2" data-placeholder="Pilih Nama Tagihan">
                                    @isset($post)
                                        @foreach($post as $item)
                                            <option value="{{ $item->tagihan }}">{{ $item->tagihan }}</option>
                                        @endforeach
                                    @endisset
                                </select>
                            </div>
                        </div>
                        <div class="col-lg-6">
                            <div class="mb-4">
                                <label class="form-label" for="filter[sekolah]">Sekolah</label>
                                <select class="form-select" id="filter[sekolah]" name="filter[sekolah]"
                                        data-control="select2" data-placeholder="Pilih Sekolah">
                                    <option value="all">Semua</option>
                                    @isset($sekolahList)
                                        @foreach($sekolahList as $item)
                                            <option value="{{ $item->CODE01 }}">
                                                {{ $item->DESC01 ?: $item->CODE01 }}
                                            </option>
                                        @endforeach
                                    @endisset
                                </select>
                            </div>
                            <div class="mb-4">
                                <label class="form-label" for="filter[angkatan]">Angkatan</label>
                                <select class="form-select" id="filter[angkatan]" name="filter[angkatan]"
                                        data-control="select2" data-placeholder="Pilih Angkatan">
                                    <option value="all">Semua</option>
                                    @isset($thn_aka)
                                        @foreach($thn_aka as $item)
                                            <option value="{{ $item->thn_aka }}">{{ $item->thn_aka }}</option>
                                        @endforeach
                                    @endisset
                                </select>
                            </div>
                            <div class="mb-4">
                                <label class="form-label" for="filter[kelas]">Kelas</label>
                                <select class="form-select" id="filter[kelas]" name="filter[kelas]"
                                        data-control="select2" data-placeholder="Pilih Kelas">
                                    <option value="all">Semua</option>
                                    @isset($kelas)
                                        @foreach($kelas as $item)
                                            <option value="{{ $item->unit }}~~{{ $item->jenjang }}~~{{ $item->kelas }}">
                                                {{ $item->unit }} - {{ $item->jenjang }} {{ $item->kelas }}
                                            </option>
                                        @endforeach
                                    @endisset
                                </select>
                            </div>
                            <div class="mb-4">
                                <label class="form-label" for="filter[siswa]">Siswa (NIS / Nama)</label>
                                <input class="form-control" id="filter[siswa]" name="filter[siswa]"
                                       placeholder="Masukkan NIS atau Nama Siswa">
                            </div>
                        </div>
                    </div>
                    <div class="d-flex justify-content-end flex-wrap gap-3">
                        <button type="button" class="btn btn-google-plus" id="btn-cetak-rekap">
                            <span class="ri-file-pdf-2-line me-2"></span>
                            Cetak Rekap Tunggakan
                        </button>
                        <button type="reset" class="btn btn-secondary">
                            <span class="ri-reset-left-line me-2"></span>
                            Reset
                        </button>
                        <button type="submit" class="btn btn-primary">
                            <span class="ri-search-line me-2"></span>
                            Cari
                        </button>
                    </div>
                </fieldset>
            </form>
        </div>
        <div class="card-datatable table-responsive text-nowrap">
            <table class="table table-sm table-bordered table-hover" id="main_table">
                <thead class="table-light"></thead>
                <tbody></tbody>
            </table>
        </div>
        <div class="card-footer">
            <div class="d-flex justify-content-end align-items-center gap-2 flex-wrap">
                <span class="fw-semibold">Total Tunggakan:</span>
                <span id="total-tunggakan-summary" class="fw-bold text-primary fs-5">Rp 0</span>
            </div>
        </div>
    </div>
@endsection

@section('script')
    <script src="{{ asset('main/libs/datatables-bs5/datatables-bootstrap5.js') }}"></script>
    <script src="{{ asset('js/datatableCustom/Datatable-0-4.min.js') }}?v=20261208"></script>
    <script src="{{ asset('main/libs/select2/select2.js') }}"></script>
    <script src="{{ asset('main/libs/bootstrap-datepicker/bootstrap-datepicker.js') }}"></script>

    <script>
        const csrfToken = $('meta[name="csrf-token"]').attr('content');
        const totalUrl = @json(route('admin.keuangan.tagihan-siswa.tunggakan-siswa.get-total'));
        const cetakUrl = @json(route('admin.keuangan.tagihan-siswa.tunggakan-siswa.cetak-rekap'));

        let dtOptions = {
            formId: 'filter-form',
            tableId: 'main_table',
            columnUrl: @json($columnsUrl ?? null),
            dataUrl: @json($datasUrl ?? null),
            dataColumns: [],
            thead: true,
            tfoot: true,
            paging: true,
            searching: true,
            fixedHeader: false,
            pageLength: 10,
            lengthMenu: [10, 25, 50, 75, 100],
        };

        function formatRp(n) {
            return new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR',
                minimumFractionDigits: 0, maximumFractionDigits: 0
            }).format(Number(n) || 0);
        }

        document.addEventListener('DOMContentLoaded', function () {
            const select2 = $(`[data-control='select2']`);
            if (select2.length) {
                select2.each(function () {
                    const $this = $(this);
                    $this.wrap('<div class="position-relative"></div>').select2({
                        placeholder: $this.data('placeholder') || 'Pilih',
                        dropdownParent: $this.parent(),
                        allowClear: true,
                        width: '100%',
                    });
                });
            }

            $('#dari_tanggal, #sampai_tanggal').datepicker({
                format: 'dd-mm-yyyy',
                autoclose: true,
                todayHighlight: true,
                language: 'id',
            });

            function syncModeTanggal() {
                const mode = String($('#mode_tanggal').val() || 'tunggal');
                const isRange = mode === 'range';
                $('#wrap-dari-tanggal').toggle(isRange);
                $('#tanggal-help').text(isRange
                    ? 'Mode range: tunggakan dengan tanggal tagihan di antara Dari & Sampai.'
                    : 'Mode tunggal: semua tunggakan sampai tanggal ini.');
                if (!isRange) {
                    $('#dari_tanggal').val('');
                }
            }
            $('#mode_tanggal').on('change', syncModeTanggal);
            syncModeTanggal();

            function validateTanggal() {
                if (!$('#sampai_tanggal').val()) {
                    if (typeof warningAlert === 'function') warningAlert('Sampai Tanggal wajib diisi');
                    else alert('Sampai Tanggal wajib diisi');
                    return false;
                }
                if (String($('#mode_tanggal').val() || '') === 'range' && !$('#dari_tanggal').val()) {
                    if (typeof warningAlert === 'function') warningAlert('Dari Tanggal wajib diisi untuk mode range');
                    else alert('Dari Tanggal wajib diisi untuk mode range');
                    return false;
                }
                return true;
            }

            if (dtOptions.dataUrl && dtOptions.columnUrl) {
                getDT(dtOptions);

                const filterForm = $(`#${dtOptions.formId}`);
                filterForm.on('submit', function (e) {
                    e.preventDefault();
                    if (!validateTanggal()) return;
                    dataReFilter(dtOptions.tableId);
                });
                filterForm.on('reset', function () {
                    setTimeout(function () {
                        $('#mode_tanggal').val('tunggal').trigger('change');
                        $('#dari_tanggal').val('');
                        $('#sampai_tanggal').val(@json(now()->format('d-m-Y')));
                        select2.not('#mode_tanggal').val(null).trigger('change');
                        syncModeTanggal();
                        dataReFilter(dtOptions.tableId);
                    }, 0);
                });

                let totalReq = null;
                const loadTotal = function () {
                    $('#total-tunggakan-summary').text('Menghitung...');
                    if (totalReq && totalReq.abort) totalReq.abort();
                    totalReq = $.ajax({
                        url: totalUrl,
                        type: 'GET',
                        data: filterForm.serialize(),
                        headers: {'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json'},
                    }).done(function (res) {
                        $('#total-tunggakan-summary').text(formatRp(res && res.totalTunggakan));
                    }).fail(function () {
                        $('#total-tunggakan-summary').text(formatRp(0));
                    });
                };

                const waitDt = function (tries) {
                    const dt = DT && DT[dtOptions.tableId];
                    if (!dt || !dt.on) {
                        if ((tries || 0) < 40) setTimeout(function () { waitDt((tries || 0) + 1); }, 250);
                        return;
                    }
                    dt.on('xhr.dt', loadTotal);
                    loadTotal();
                };
                waitDt(0);
            }

            $('#btn-cetak-rekap').on('click', function () {
                if (!validateTanggal()) return;
                if (typeof loadingAlert === 'function') {
                    loadingAlert('Membuat rekap tunggakan...');
                }
                $.ajax({
                    url: cetakUrl,
                    type: 'GET',
                    data: $('#filter-form').serialize(),
                    xhrFields: {responseType: 'blob'},
                    headers: {'X-CSRF-TOKEN': csrfToken},
                    timeout: 60000,
                }).done(function (response) {
                    const blob = new Blob([response], {type: 'application/pdf'});
                    const URL = window.URL || window.webkitURL;
                    window.open(URL.createObjectURL(blob), '_blank');
                    if (typeof successAlert === 'function') successAlert('Rekap tunggakan terbuka di tab baru');
                }).fail(function (xhr) {
                    let msg = 'Gagal cetak rekap tunggakan';
                    try {
                        if (xhr.responseJSON && xhr.responseJSON.message) {
                            msg = xhr.responseJSON.message;
                        } else if (xhr.responseText) {
                            const parsed = JSON.parse(xhr.responseText);
                            if (parsed.message) msg = parsed.message;
                        }
                    } catch (e) {}
                    if (typeof errorAlert === 'function') errorAlert(msg);
                    else alert(msg);
                });
            });
        });
    </script>
@endsection
