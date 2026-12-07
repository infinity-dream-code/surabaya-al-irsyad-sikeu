@extends('layouts.admin_new')
@section('style')
    <style>
        .var-chip {
            cursor: pointer;
            user-select: none;
        }
        .var-chip:hover {
            filter: brightness(0.95);
        }
        #preview_pesan {
            white-space: pre-wrap;
            word-break: break-word;
            min-height: 160px;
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

    <form id="form-redaksi">
        @csrf
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">{{($dataTitle??$mainTitle)}}</h5>
            </div>
            <div class="card-body">
                <div class="mb-4">
                    <label class="form-label fw-semibold">Sisipkan variabel (klik saja)</label>
                    <div class="d-flex flex-wrap gap-2" id="var-list">
                        @foreach($variables as $var)
                            <button type="button"
                                    class="btn btn-sm btn-outline-primary var-chip"
                                    data-var="{{ $var['key'] }}"
                                    title="Contoh: {{ $var['contoh'] }}">
                                {{ $var['label'] }}
                                <code class="ms-1">{{ $var['key'] }}</code>
                            </button>
                        @endforeach
                    </div>
                    <div class="form-text mt-2">
                        Klik nama variabel untuk menaruhnya di posisi kursor pada kotak redaksi.
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label required" for="template">Redaksi pesan</label>
                    <textarea class="form-control" name="template" id="template" rows="14"
                              placeholder="Tulis redaksi pesan di sini...">{{ $template }}</textarea>
                </div>

                <div class="mb-2">
                    <label class="form-label fw-semibold">Pratinjau (contoh data)</label>
                    <div id="preview_pesan" class="border rounded p-3 bg-light"></div>
                </div>
            </div>
            <div class="card-footer border-0 pt-0">
                <div class="d-flex justify-content-end gap-3 flex-wrap">
                    <button type="button" class="btn btn-outline-secondary" id="btn-reset-redaksi">
                        <span class="ri-refresh-line me-2"></span>Reset Bawaan
                    </button>
                    <button type="submit" class="btn btn-primary">
                        <span class="ri-save-line me-2"></span>Simpan Redaksi
                    </button>
                </div>
            </div>
        </div>
    </form>
@endsection

@section('script')
    <script>
        const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        const textarea = document.getElementById('template');
        const preview = document.getElementById('preview_pesan');
        const contohVars = @json(collect($variables)->mapWithKeys(fn ($v) => [$v['key'] => $v['contoh']]));

        function insertAtCursor(input, text) {
            const start = input.selectionStart ?? input.value.length;
            const end = input.selectionEnd ?? input.value.length;
            const before = input.value.substring(0, start);
            const after = input.value.substring(end);
            input.value = before + text + after;
            const pos = start + text.length;
            input.focus();
            input.setSelectionRange(pos, pos);
            updatePreview();
        }

        function updatePreview() {
            let text = textarea.value || '';
            Object.keys(contohVars).forEach(function (key) {
                text = text.split(key).join(contohVars[key]);
            });
            // alias lama
            text = text.split('{nama_anak}').join(contohVars['{nama_siswa}'] || '');
            text = text.split('{nama_orang_tua}').join(contohVars['{ortu}'] || '');
            preview.textContent = text;
        }

        document.querySelectorAll('.var-chip').forEach(function (btn) {
            btn.addEventListener('click', function () {
                insertAtCursor(textarea, btn.getAttribute('data-var'));
            });
        });

        textarea.addEventListener('input', updatePreview);
        updatePreview();

        document.getElementById('form-redaksi').addEventListener('submit', function (e) {
            e.preventDefault();
            loadingAlert('Menyimpan redaksi...');
            $.ajax({
                url: '{{ route('admin.keuangan.kirim-wa.redaksi-wa-tagihan.store') }}',
                type: 'POST',
                data: {
                    _token: csrfToken,
                    template: textarea.value,
                },
                headers: {'X-CSRF-TOKEN': csrfToken},
            }).done(function (res) {
                successAlert(res.message || 'Tersimpan');
            }).fail(function (xhr) {
                errorAlert(xhr.responseJSON?.message || 'Gagal menyimpan redaksi');
            });
        });

        document.getElementById('btn-reset-redaksi').addEventListener('click', function () {
            loadingAlert('Mengembalikan redaksi bawaan...');
            $.ajax({
                url: '{{ route('admin.keuangan.kirim-wa.redaksi-wa-tagihan.reset') }}',
                type: 'POST',
                data: {_token: csrfToken},
                headers: {'X-CSRF-TOKEN': csrfToken},
            }).done(function (res) {
                textarea.value = res.template || '';
                updatePreview();
                successAlert(res.message || 'Direset');
            }).fail(function (xhr) {
                errorAlert(xhr.responseJSON?.message || 'Gagal reset redaksi');
            });
        });
    </script>
@endsection
