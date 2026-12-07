<?php

namespace App\Http\Controllers\Admin\Keuangan\KirimWa;

use App\Http\Controllers\Controller;
use App\Support\WhatsappHelper;
use Illuminate\Http\Request;

class RedaksiWaTagihanController extends Controller
{
    private string $title = 'Keuangan';
    private string $mainTitle = 'Kirim WA';
    private string $dataTitle = 'Redaksi WA Tagihan';

    public function index()
    {
        $data['title'] = $this->title;
        $data['mainTitle'] = $this->mainTitle;
        $data['dataTitle'] = $this->dataTitle;
        $data['template'] = WhatsappHelper::getTagihanTemplate();
        $data['variables'] = WhatsappHelper::tagihanVariables();
        $data['defaultTemplate'] = WhatsappHelper::defaultTagihanTemplate();

        return view('admin.keuangan.kirim_wa.redaksi_wa_tagihan.index', $data);
    }

    public function store(Request $request)
    {
        $request->validate([
            'template' => ['required', 'string', 'max:5000'],
        ], [], [
            'template' => 'Redaksi',
        ]);

        WhatsappHelper::saveTagihanTemplate((string) $request->input('template'));

        return response()->json([
            'message' => 'Redaksi Notif WA Tagihan berhasil disimpan.',
        ]);
    }

    public function reset()
    {
        WhatsappHelper::saveTagihanTemplate(WhatsappHelper::defaultTagihanTemplate());

        return response()->json([
            'message' => 'Redaksi dikembalikan ke bawaan.',
            'template' => WhatsappHelper::defaultTagihanTemplate(),
        ]);
    }
}
