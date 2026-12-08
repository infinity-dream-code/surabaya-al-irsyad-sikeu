@extends('layouts.admin_new')
@section('style')
    <link rel="stylesheet" href="{{asset('main/libs/select2/select2.css')}}">

    <style>
        .input-tagihan {
            min-width: 200px;
        }
    </style>
    <style>
        table.dataTable tr.selected {
            border-top: 2px solid var(--bs-primary);
            border-bottom: 2px solid var(--bs-primary);
            border-left: none;
            border-right: none;
        }
    </style>

    <link rel="stylesheet" href="{{asset('main/libs/datatables-bs5/datatables.bootstrap5.css')}}">
    <link rel="stylesheet" href="{{asset('main/libs/datatables-responsive-bs5/responsive.bootstrap5.css')}}">
    <link rel="stylesheet" href="{{asset('main/libs/datatables-select-bs5/select.bootstrap5.css')}}">
    <link rel="stylesheet" href="{{asset('main/libs/datatables-checkboxes-jquery/datatables.checkboxes.css')}}">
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
            <li class="breadcrumb-item">
                {{$title}}
            </li>
        @endif
        @if(isset($mainTitle))
            <li class="breadcrumb-item">
                {{$mainTitle}}
            </li>
        @endif
        @if(isset($dataTitle) && isset($mainTitle) && $mainTitle != $dataTitle)
            <li class="breadcrumb-item active">
                {{$dataTitle}}
            </li>
        @endif
    </ul>

    <form id="create-form" class="mainForm">
        @csrf
        <div class="card mb-6">
            <div class="card-header header-elements">
                <h5 class="mb-0 me-2">{{($dataTitle??$mainTitle)}}</h5>
                <div class="card-header-elements ms-auto">
                    <div class="w-100">
                        <div class="row">
                            <div class="d-flex justify-content-center justify-content-md-end gap-4">
                                {{--                                <a type="button" class="btn btn-success"--}}
                                {{--                                   href="{{ route('admin.keuangan.tagihan-siswa.buat-tagihan.import.index') }}"--}}
                                {{--                                   title="Import Tagihan">--}}
                                {{--                                    <span class="ri-file-excel-2-line me-2"></span>--}}
                                {{--                                    Import Tagihan--}}
                                {{--                                </a>--}}
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="card-body py-0">
                <form id="filterForm">
                    <h5>Filter</h5>
                    <div class="row row-cols-lg-2 row-cols-1 row-gap-5">
                        <div class="col order-0">
                            <div class="row d-flex align-items-center">
                                <div class="col-3">
                                    <label class="required form-label" for="tahun_pelajaran">
                                        Tahun Pelajaran
                                    </label>
                                </div>
                                <div class="col">
                                    <select class="form-select form-select-sm" id="tahun_pelajaran"
                                            name="tahun_pelajaran" data-width="100%"
                                            data-control="select2"
                                            data-placeholder="Pilih Tahun Pelajaran">
                                        <option value=""></option>
                                        @isset($thn_aka)
                                            @foreach($thn_aka as $item)
                                                <option
                                                    value="{{$item->thn_aka}}">{{$item->thn_aka}}</option>
                                            @endforeach
                                        @else
                                            <option>data kosong</option>
                                        @endisset
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="col order-2">
                            <div class="row d-flex align-items-center">
                                <div class="col-3">
                                    <label class="form-label" for="cari_siswa">
                                        Nis / Nama
                                    </label>
                                </div>
                                <div class="col">
                                    <input class="form-control" id="cari_siswa" name="cari_siswa"
                                           placeholder="Nis / Nama">
                                </div>
                            </div>
                        </div>
                        <div class="col order-1">
                            <div class="row d-flex align-items-center">
                                <div class="col-3">
                                    <label class="required form-label" for="tahun_angkatan">
                                        Tahun Angkatan
                                    </label>
                                </div>
                                <div class="col">
                                    <select class="form-select form-select-sm" id="tahun_angkatan"
                                            name="tahun_angkatan" data-width="100%"
                                            data-control="select2"
                                            data-placeholder="Pilih Tahun Akademik">
                                        <option value=""></option>
                                        @isset($thn_aka)
                                            @foreach($thn_aka as $item)
                                                <option
                                                    value="{{$item->thn_aka}}">{{$item->thn_aka}}</option>
                                            @endforeach
                                        @else
                                            <option>data kosong</option>
                                        @endisset
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="col order-3">
                            <div class="row d-flex align-items-center">
                                <div class="col-3">
                                    <label class="form-label" for="kelas">
                                        Kelas
                                    </label>
                                </div>
                                <div class="col">
                                    <select class="form-select" id="kelas" name="kelas"
                                            data-control="select2" data-placeholder="">
                                        <option></option>
                                        @isset($kelas)
                                            @foreach($kelas as $item)
                                                <option value="{{$item->id}}">
                                                    {{$item->unit}} - {{$item->jenjang}} {{$item->kelas}} </option>
                                            @endforeach
                                        @else
                                            <option>data kosong</option>
                                        @endisset
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="col order-4">
                            <div class="row d-flex align-items-center">
                                <div class="col-3">
                                    <label class="form-label" for="fungsi">
                                        Fungsi
                                    </label>
                                </div>
                                <div class="col">
                                    <input class="form-control" id="fungsi" name="fungsi"
                                           placeholder="" readonly>
                                </div>
                            </div>
                        </div>
                        <div class="col order-5">
                            <div class="row d-flex align-items-center">
                                <div class="col-3">
                                    <label class="form-label" for="nama_tagihan">
                                        Nama Tagihan
                                    </label>
                                </div>
                                <div class="col">
                                    <select class="form-select" id="nama_tagihan" name="nama_tagihan"
                                            data-control="select2" data-placeholder="Pilih tagihan">
                                        <option value=""></option>
                                        @isset($tagihan)
                                            @foreach($tagihan as $item)
                                                <option
                                                    value="{{ $item->NamaAkun }}"
                                                    data-kode-akun="{{ $item->KodeAkun }}">{{ $item->NamaAkun }}</option>
                                            @endforeach
                                        @else
                                            <option>data kosong</option>
                                        @endisset
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="col order-6">
                            <div class="row d-flex align-items-center">
                                <div class="col-3">
                                    <label class="form-label required" for="bulan" id="label-bulan">
                                        Bulan
                                    </label>
                                </div>
                                <div class="col">
                                    <select class="form-select" id="bulan" name="bulan"
                                            data-control="select2" data-placeholder="Pilih bulan">
                                        <option value=""></option>
                                        <option value="__none__">Tanpa bulan</option>
                                        <option value="07">Juli</option>
                                        <option value="08">Agustus</option>
                                        <option value="09">September</option>
                                        <option value="10">Oktober</option>
                                        <option value="11">November</option>
                                        <option value="12">Desember</option>
                                        <option value="01">Januari</option>
                                        <option value="02">Februari</option>
                                        <option value="03">Maret</option>
                                        <option value="04">April</option>
                                        <option value="05">Mei</option>
                                        <option value="06">Juni</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>

                <div class="w-100 py-5">
                    <div class="row">
                        <div class="d-flex justify-content-center justify-content-md-end gap-4">
                            <button type="reset" class="btn btn-outline-secondary button_reset_cari">
                                <span class="ri-reset-left-line me-2"></span>
                                Reset
                            </button>
                            <button type="button" class="btn btn-outline-primary button_cari_cari">
                                <span class="ri-search-line me-2"></span>
                                Cari
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="card-datatable table-responsive text-nowrap px-5card-siswa">
                <table class="table table-sm table-bordered table-hover"
                       id="table-siswa">
                    <thead class="table-light">
                    </thead>
                    <tbody>
                    </tbody>
                </table>
            </div>

            <div class="card-datatable table-responsive text-nowrap px-5card-siswa">
                <table class="table table-sm table-bordered table-hover"
                       id="table-post">
                    <thead class="table-light">
                    </thead>
                    <tbody>
                    </tbody>
                </table>
            </div>

            <div class="card-footer border-0">
                <div class="w-100">
                    <div class="row">
                        <div class="d-flex justify-content-center justify-content-md-end gap-4">
                            <button type="submit" value="Buat Tagihan" class="btn btn-primary">
                                <span class="ri-add-line me-2"></span>
                                Buat Tagihan
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
@endsection

@section('script')
    <script src="{{asset('main/libs/select2/select2.js')}}"></script>
    <script src="{{asset('main/libs/datatables-bs5/datatables-bootstrap5.js')}}"></script>

    <script>
        // const date = new Date();
        // const year = date.getFullYear();
        // const month = String(date.getMonth() + 1).padStart(2, '0');
        // const formattedDate = `${year}${month}`;
        // const fungsiInput = document.getElementById('fungsi');
        // fungsiInput.value = formattedDate;


        let dataColumns = [];
        let dataTableInit;
        let formId = '';
        let tableId = 'main_table';
        const csrfToken = $('meta[name="csrf-token"]').attr('content');
        const select2 = $(`[data-control='select2']`);
        let htmlTable = '';
        let tableSiswa;
        let tablePost;
        let cardSiswa = $('.card-siswa');
        let mainElementId = 'tagihan[0][post]';

        let fileIdCOunt = 1;

        function clearErrorMessages(formId) {
            const form = document.querySelector(`#${formId}`);
            const errorElements = form.querySelectorAll('.invalid-feedback');
            const errorClass = form.querySelectorAll('.is-invalid');

            errorElements.forEach(element => element.textContent = '');
            errorClass.forEach(element => element.classList.remove('is-invalid'));
        }

        function resetSelect2(elementId) {
            $('#' + elementId).val(null).trigger('change');
        }

        function resetTextInput(elementId) {
            $('#' + elementId).val('');
        }

        function detailForm(data) {
            let input = [
                $('#id_thn_aka'),
                $('#kelas'),
                $('#cari_siswa'),
            ];
            input.forEach(function (item, key) {
                if (!data[key]) {
                    item.parent().parent().parent().parent().addClass('d-none');
                    item.prop('required', false);
                } else {
                    item.parent().parent().parent().parent().removeClass('d-none');
                    item.prop('required', true);
                }
                resetMainForm();
                // console.log(key, data[key], item);
            })
        }

        function resetMainForm() {
            resetSelect2('tahun_pelajaran');
            resetSelect2('tahun_angkatan');
            resetSelect2('kelas');
            resetSelect2('nama_tagihan');
            resetSelect2('bulan');
            resetTextInput('cari_siswa');
            $('#fungsi').val('');
        }

        function refreshDataTable(newData = []) {
            tableSiswa.rows().deselect();
            tableSiswa.clear();
            tableSiswa.rows.add(newData);
            tableSiswa.draw();
            // newData.length === 0 ? '' : $('.select-all').prop('checked', true);
        }

        function refreshDataTableMasterHarga(newData = []) {
            tablePost.rows().deselect();
            tablePost.clear();
            tablePost.rows.add(newData);
            tablePost.draw();
        }

        async function getSiswa(Angkatan, jenjang, Kelas, siswa = null) {
            let url = '{{route('admin.keuangan.tagihan-siswa.buat-tagihan.get-siswa')}}';
            let ajaxOptions = {
                url: url,
                type: 'get',
                datatype: 'json',
                data: {
                    'angkatan': Angkatan,
                    'jenjang': jenjang,
                    'kelas': Kelas,
                    'cari_siswa': siswa
                },
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                },
            }

            $.ajax(ajaxOptions).done(function (response) {
                refreshDataTable(response.data);
            }).fail(function (xhr) {
                if (xhr.status === 422) {
                    errorAlert('Gagal mendapat data siswa')
                } else if (xhr.status === 419) {
                    errorAlert('Sesi anda telah habis, Silahkan Login Kembali')
                } else if (xhr.status === 500) {
                    errorAlert('Tidak dapat terhubung ke server, Silahkan periksa koneksi internet anda')
                } else if (xhr.status === 403) {
                    errorAlert('Anda tidak memiliki izin untuk mengakses halaman ini')
                } else if (xhr.status === 404) {
                    errorAlert('Halaman tidak ditemukan')
                } else {
                    errorAlert('Terjadi kesalahan, silahkan coba memuat ulang halaman')
                }
            })
        }

        async function getMasterHarga(Angkatan, kelas) {
            let url = '{{route('admin.keuangan.tagihan-siswa.buat-tagihan.get-master-harga')}}';
            let ajaxOptions = {
                url: url,
                type: 'get',
                datatype: 'json',
                data: {
                    'thn_aka': Angkatan,
                    'kelas': kelas,
                },
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                },
            }

            $.ajax(ajaxOptions).done(function (response) {
                refreshDataTableMasterHarga(response.data);
            }).fail(function (xhr) {
                if (xhr.status === 422) {
                    errorAlert('Gagal mendapat data siswa')
                } else if (xhr.status === 419) {
                    errorAlert('Sesi anda telah habis, Silahkan Login Kembali')
                } else if (xhr.status === 500) {
                    errorAlert('Tidak dapat terhubung ke server, Silahkan periksa koneksi internet anda')
                } else if (xhr.status === 403) {
                    errorAlert('Anda tidak memiliki izin untuk mengakses halaman ini')
                } else if (xhr.status === 404) {
                    errorAlert('Halaman tidak ditemukan')
                } else {
                    errorAlert('Terjadi kesalahan, silahkan coba memuat ulang halaman')
                }
            })
        }

        document.addEventListener("DOMContentLoaded", function () {
            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                }
            });

            const createForm = $('#create-form');
            const languageKey = 'datatables_id_language';
            const languageUrl = '/js/datatableCustom/id.json';

            async function fetchLanguageFile() {
                try {
                    const response = await fetch(languageUrl);
                    if (!response.ok) throw new Error('Network response was not ok');
                    const data = await response.json();
                    localStorage.setItem(languageKey, JSON.stringify(data)); // Save to localStorage
                    return data;
                } catch (error) {
                    console.error('Error fetching language file:', error);
                    return null;
                }
            }

            let languageData = localStorage.getItem(languageKey);

            async function getDTLang() {
                if (!languageData) {
                    languageData = await fetchLanguageFile();
                } else {
                    languageData = JSON.parse(languageData);
                }
            }

            getDTLang();

            tableSiswa = $('#table-siswa').DataTable({
                columns: [
                    {data: 'CUSTID'},
                    {data: 'nis', title: 'NIS'},
                    {data: 'nama', title: 'NAMA'},
                    {data: 'kelas', title: 'Kelas'},
                    {data: 'jenjang', title: 'Jenjang'},
                    {data: 'angkatan', title: 'Angkatan'},
                ],
                columnDefs: [
                    {
                        targets: 0,
                        searchable: false,
                        orderable: false,
                        render: function (data) {
                            return `<input type="checkbox" id="siswa-checkbox-${data}" class="dt-checkboxes form-check-input checkbox-siswa" value="${data}">`;
                        },
                        checkboxes: {
                            selectRow: true,
                            selectAllRender: '<input id="siswa-checkbox-all" name="siswa-checkbox" type="checkbox" class="form-check-input select-all">'
                        },
                        className: 'text-center',
                    },
                ],
                language: {
                    ...languageData,
                    emptyTable: "Tidak ada siswa yang sesuai kriteria pencarian"
                },

                paging: true,
                serverSide: false,
                searching: false,
                lengthChange: false,
                pageLength: 10,
                order: [[1, 'desc']],
                select: {
                    style: 'multi'
                },
                scrollX: true,
            });

            tablePost = $('#table-post').DataTable({
                columns: [
                    {data: 'kode_akun', title: ''},
                    {data: 'kode_akun', title: 'KODE'},
                    {data: 'nama_akun', title: 'NAMA AKUN'},
                    {data: 'nominal', title: 'NOMINAL'},
                ],
                columnDefs: [
                    {
                        targets: 0,
                        searchable: false,
                        orderable: false,
                        render: function (data) {
                            return `<input type="checkbox" id="table-post-checkbox-${data}" class="dt-checkboxes form-check-input checkbox-tagihan" value="${data}">`;
                        },
                        className: 'text-center',
                    }, {
                        targets: 3,
                        searchable: false,
                        orderable: false,
                        render: function (data, type, row) {
                            let val = parseInt(data, 10);
                            if (isNaN(val) || val < 0) val = 0;
                            val = val.toLocaleString('id-ID');
                            return `
                            <div class="input-group input-tagihan">
                                <span class="input-group-text bg-body">Rp</span>
                                <input type="text" class="form-control bg-body rounded-end nominal-input formattedNumber"
                                    id="tagihan_${row.kode_akun}_nominal" autocomplete="off" placeholder="Nominal Tagihan" value="${val}" readonly>
                                <div class="invalid-feedback" role="alert"></div>
                            </div>
                            `;
                        },
                        className: 'text-center',
                    },
                ],
                language: {
                    ...languageData,
                    emptyTable: "Klik tombol cari"
                },

                paging: true,
                serverSide: false,
                searching: false,
                lengthChange: false,
                pageLength: 10,
                order: [[1, 'desc']],
                select: {style: 'single'},
                scrollX: true,
            });

            createForm.on('reset', function (e) {
                setTimeout(function () {
                    refreshDataTable();
                    refreshDataTableMasterHarga();
                    cardSiswa.addClass('d-none');
                    cardSiswa.prev().addClass('d-none');
                    const select2InForm = select2.filter(`#create-form [data-control='select2']`);
                    $('#main_table tbody tr:not(:first)').remove();
                    let element = $('#' + mainElementId.replace(/([[\]])/g, '\\$1'));
                    if (element) {
                        element.trigger('change');
                    }
                    if (select2InForm.length) {
                        select2InForm.each(function () {
                            let $this = $(this);
                            $this.trigger('change');
                        });
                    }
                }, 0)
            });

            createForm.on('submit', function (e) {
                e.preventDefault();

                if (!$('#nama_tagihan').val()) {
                    errorAlert('Nama Tagihan wajib dipilih (contoh: SPP). Detail akun dipilih di tabel bawah.');
                    return;
                }
                const bulanVal = String($('#bulan').val() || '');
                if (isSppNamaTagihan()) {
                    if (!bulanVal || bulanVal === '__none__' || !$('#fungsi').val()) {
                        errorAlert('Untuk SPP, Bulan wajib dipilih agar Nama Tagihan tersusun (contoh: SPP Mei).');
                        return;
                    }
                } else if (!bulanVal) {
                    errorAlert('Pilih Bulan, atau pilih "Tanpa bulan" jika nama tagihan tidak memakai bulan.');
                    return;
                } else if (!$('#fungsi').val()) {
                    createPeriode();
                    if (!$('#fungsi').val()) {
                        errorAlert('Tahun pelajaran wajib dipilih agar periode tagihan terisi.');
                        return;
                    }
                }

                let url = '{{route('admin.keuangan.tagihan-siswa.buat-tagihan.store')}}';
                let tipe = 'POST';
                const formId = createForm.attr('id');
                let data = createForm.serialize();

                // Pakai checkbox (bukan hanya DataTables selected) agar tidak kelewat
                let siswaCount = 0;
                tableSiswa.rows().every(function () {
                    let row = this.node();
                    let checkbox = $(row).find('.checkbox-siswa');
                    if (checkbox.is(':checked')) {
                        data += '&siswa[]=' + encodeURIComponent(checkbox.val());
                        siswaCount++;
                    }
                });

                let tagihanCount = 0;
                tablePost.rows().every(function () {
                    let row = this.node();
                    let checkbox = $(row).find('.checkbox-tagihan');
                    let rowData = tablePost.row(row).data();

                    if (checkbox.is(':checked')) {
                        let checkVal = encodeURIComponent(checkbox.val());
                        let nominalInput = $(row).find('.nominal-input');
                        let nominalVal = encodeURIComponent(String(nominalInput.val() || '').trim());
                        let namaAkun = encodeURIComponent(rowData?.nama_akun || '');

                        // nama_akun = detail tagihan (KodePost), jangan timpa Nama Tagihan
                        data += `&tagihan[${checkVal}][tagihan]=` + checkVal;
                        data += `&tagihan[${checkVal}][nominal]=` + nominalVal;
                        data += `&tagihan[${checkVal}][nama_akun]=` + namaAkun;
                        tagihanCount++;
                    }
                });

                if (siswaCount === 0) {
                    errorAlert('Pilih minimal satu siswa');
                    return;
                }
                if (tagihanCount === 0) {
                    errorAlert('Pilih akun/tagihan di tabel bawah');
                    return;
                }

                data += '&nama_tagihan=' + encodeURIComponent($('#nama_tagihan').val());
                data += '&bulan=' + encodeURIComponent($('#bulan').val());
                data += '&fungsi=' + encodeURIComponent($('#fungsi').val());
                data += "&_token=" + csrfToken;

                loadingAlert();

                let ajaxOptions = {
                    url: url,
                    type: tipe,
                    data: data,
                    datatype: 'json',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                    },
                }
                clearErrorMessages(formId)
                $.ajax(ajaxOptions).done(function (responses) {
                    document.getElementById(formId).reset();
                    successAlert(responses.message);
                }).fail(function (xhr) {
                    if (xhr.status === 422) {
                        const errMessage = xhr.responseJSON?.message || 'Data gagal dibuat';
                        errorAlert(errMessage);
                        const errors = xhr.responseJSON?.errors || xhr.responseJSON?.error;
                        if (errors && typeof errors === 'object' && !Array.isArray(errors) && typeof errors !== 'string') {
                            for (const [key, value] of Object.entries(errors)) {
                                const msg = Array.isArray(value) ? value[0] : value;
                                const field = $(`[name="${key}"]`);
                                field.addClass('is-invalid');
                                field.next('.invalid-feedback').html(msg);
                            }
                        }
                    } else if (xhr.status === 419) {
                        errorAlert('Sesi anda telah habis, Silahkan Login Kembali');
                    } else if (xhr.status === 500) {
                        errorAlert('Tidak dapat terhubung ke server, Silahkan periksa koneksi internet anda');
                    } else if (xhr.status === 403) {
                        errorAlert('Anda tidak memiliki izin untuk mengakses halaman ini');
                    } else if (xhr.status === 404) {
                        errorAlert('Halaman tidak ditemukan');
                    } else {
                        errorAlert('Terjadi kesalahan, silahkan coba memuat ulang halaman');
                    }
                })
            })

            let jenis = $('#jenis');
            jenis.on('change', function (e) {
                let isChecked = $(this).is(':checked');
                if (jenis.val() === 1) {
                    row.find('tagihan[*]cicilan').prop('readonly', isChecked);
                    row.find('tagihan[*]cicilan').prop('required', !isChecked);
                }
            })

            document.querySelector('#table-post tbody').addEventListener('click', function (e) {
                if ((e.target.tagName.toLowerCase() === 'input' || e.target.closest('input')) && e.target.type === 'text') {
                    e.stopPropagation();
                } else {
                    if (!e.target.classList.contains('checkbox-tagihan')) {
                        const row = e.target.closest('tr');
                        if (row) {
                            const checkbox = row.querySelector('.checkbox-tagihan');
                            if (checkbox) {
                                checkbox.checked = !checkbox.checked;
                                checkbox.dispatchEvent(new Event('change', {bubbles: true}));
                            }
                        }
                    }
                }
            });

            $(createForm).on('change', '.checkbox-tagihan', function () {
                let isChecked = $(this).is(':checked');
                let row = $(this).closest('tr');
                let rowData = tablePost.row(row).data();

                if (isChecked) {
                    $('#table-post tbody .checkbox-tagihan').not(this).prop('checked', false);
                    $('#table-post tbody tr').not(row).find('input.form-control')
                        .prop('readonly', true).prop('required', false);
                    // Nama akun di tabel = detail tagihan, bukan Nama Tagihan (BILLNM)
                }

                row.find('input.form-control').prop('readonly', !isChecked);
                row.find('input.form-control').prop('required', isChecked);
                if (jenis.val() === 1) {
                    row.find('tagihan[*]cicilan').prop('readonly', isChecked);
                    row.find('tagihan[*]cicilan').prop('required', !isChecked);
                }
            });

            $(createForm).on('click', '.button_cari_cari', function (e) {
                let angkatan = $('#tahun_angkatan').val();
                let thn_aka = $('#tahun_pelajaran').val();
                let kelas = $('#kelas').val();
                let jenjang = $('#jenjang').val();
                let cariSiswa = $('#cari_siswa').val()
                refreshDataTable();
                refreshDataTableMasterHarga();

                if (angkatan && kelas && thn_aka) {
                    getSiswa(angkatan, jenjang, kelas, cariSiswa)
                    getMasterHarga(angkatan, kelas)
                } else {
                    warningAlert(`Pastikan telah memilih Tahun Pelajaran, Angkatan dan kelas`)
                }
            });

            $(document).on('keypress', '.formattedNumber', function (e) {
                const charCode = e.which ? e.which : e.keyCode;
                if (charCode < 48 || charCode > 57) {
                    e.preventDefault();
                }
            });

            $(document).on('input', '.formattedNumber', function (e) {
                const formattedValue = $(this).val();
                const parsedNumber = parseInt(formattedValue.replace(/\./g, ''));

                if (!isNaN(parsedNumber)) {
                    const formattedString = parsedNumber.toLocaleString('id-ID');
                    $(this).val(formattedString);
                } else {

                }
            });

            if (select2.length) {
                select2.each(function () {
                    let $this = $(this);
                    // select2Focus($this);
                    $this.wrap('<div class="position-relative"></div>').select2({
                        placeholder: 'Select value',
                        dropdownParent: $this.parent()
                    });
                });
            }

            $(document).on('change', '.select-post', function (e) {
                const selectedOption = $(this).find('option:selected');
                if (!selectedOption.val()) {
                    return;
                }
                const nominal = selectedOption.data('nominal');
                const nama = selectedOption.data('nama');
                const parentTd = this.closest('td');
                const siblingNominalInput = parentTd.nextElementSibling.nextElementSibling.querySelector('.nominal-input');
                const siblingNamaInput = parentTd.nextElementSibling.querySelector('.nama-tagihan-input');
                siblingNominalInput.value = nominal.toLocaleString('id-ID');
                siblingNamaInput.value = nama;
            });

            $('#' + mainElementId.replace(/([[\]])/g, '\\$1')).select2();

            $('#tahun_pelajaran').on('change', function (e) {
                createPeriode()
            })

            $('#nama_tagihan').on('change', function (e) {
                syncBulanFromNamaTagihan();
                toggleBulanRequirement();
                createPeriode()
            })

            $('#bulan').on('change', function () {
                createPeriode()
            })

            toggleBulanRequirement();
            createPeriode()
        });

        function isSppNamaTagihan() {
            const nama = String($('#nama_tagihan').val() || '').trim().toUpperCase();
            return nama === 'SPP' || nama.startsWith('SPP ') || /(^|[^A-Z])SPP([^A-Z]|$)/.test(nama);
        }

        function toggleBulanRequirement() {
            const $label = $('#label-bulan');
            const $bulan = $('#bulan');
            const current = String($bulan.val() || '');

            if (isSppNamaTagihan()) {
                $label.addClass('required');
                if (current === '__none__') {
                    $bulan.val('').trigger('change.select2');
                }
            } else {
                $label.removeClass('required');
                if (!current) {
                    $bulan.val('__none__').trigger('change.select2');
                }
            }
        }

        function syncBulanFromNamaTagihan() {
            const bulanDariNama = {
                JANUARI: '01', FEBRUARI: '02', MARET: '03', APRIL: '04',
                MEI: '05', JUNI: '06', JULI: '07', AGUSTUS: '08',
                SEPTEMBER: '09', OKTOBER: '10', NOVEMBER: '11', DESEMBER: '12',
            };
            const namaTagihan = String($('#nama_tagihan option:selected').val() || '').toUpperCase();
            let found = '';
            for (const [bulan, kode] of Object.entries(bulanDariNama)) {
                if (namaTagihan.includes(bulan)) {
                    found = kode;
                    break;
                }
            }
            if (found) {
                $('#bulan').val(found).trigger('change.select2');
            }
        }

        function createPeriode() {
            let tahun_pelajaran = $('#tahun_pelajaran');
            let fungsi = $('#fungsi');
            const tahunPelajaranVal = tahun_pelajaran.val();

            if (!tahunPelajaranVal) {
                fungsi.val('');
                return;
            }

            const partTahunPelajaran = tahunPelajaranVal.match(/\d{4}\/\d{4}/);
            if (!partTahunPelajaran) {
                fungsi.val('');
                return;
            }
            let partedTahunPelajaram = partTahunPelajaran[0].split("/");

            let periodeBulan = String($('#bulan').val() || '');
            // Non-SPP "Tanpa bulan": BILLAC tetap diisi (bulan berjalan), nama tagihan tanpa suffix bulan
            if (periodeBulan === '__none__') {
                periodeBulan = String(new Date().getMonth() + 1).padStart(2, '0');
            }
            if (!periodeBulan) {
                fungsi.val('');
                return;
            }

            if (periodeBulan < 7) {
                fungsi.val(partedTahunPelajaram[1] + periodeBulan)
            } else {
                fungsi.val(partedTahunPelajaram[0] + periodeBulan)
            }
        }
    </script>
@endsection
