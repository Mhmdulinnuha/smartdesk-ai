<?php 

namespace App\Services;

use App\Models\Category;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AIService
{
    public function analyzeTicket(string $title, string $description): array
    {
        $ollamaHost = config('services.ollama.host', 'http://localhost:127.0.0.1:11434');
        $model = config('services.ollama.model', 'llama3');

        $categories = Category::pluck('name')->toArray();
        $categoriesList = implode(', ', $categories);

        $prompt = <<<PROMPT
                    Anda adalah AI IT Service Desk untuk sistem SmartDesk AI.
                    Analisis laporan gangguan IT berikut:
                    Judul: {$title}
                    Deskripsi: {$description}

                    Pilihan kategori yang tersedia di sistem: [{$categoriesList}].
                    Pilihan prioritas: low, medium, high, critical.

                    Keluarkan respon HANYA dalam format JSON valid tanpa penjelasan tambahan dan tanpa markdown fence code block:
                    {
                    "summary": "Ringkasan padat masalah dalam 1 kalimat Bahasa Indonesia",
                    "suggested_category": "Salah satu dari kategori yang tersedia",
                    "suggested_priority": "low | medium | high | critical",
                    "suggestion": "1. Langkah troubleshooting pertama\\n2. Langkah troubleshooting kedua\\n3. Langkah eskalasi/verifikasi"
                    }
        PROMPT;
        try{
            $response = Http::timeout(4)->post("{$ollamaHost}/api/v1/generate", [
                'model' => $model,
                'prompt' => $prompt,
                'stream' => false,
                'format' => 'json',
            ]);
        if  ($response->successful()) {
             $data = $response->json();
             $output = json_decode($data['response'] ?? '{}', true);

             if (is_array($output) && isset($output['summary'], $output['suggested_priority'])) {
                return [
                    'summary' => (string) $output['summary'],
                    'suggested_category' => (string) ($output['suggested_category'] ?? ($categories[0] ?? 'Umum')),
                    'suggested_priority' => in_array($output['suggested_priority'] ?? '', ['low', 'medium', 'high', 'critical']) ? $output['suggested_priority']: 'medium',
                    'suggestion' => (string) ($output['suggestion'] ?? 'Lakukan diagnosis awal perangkat pengguna.'),
                    'confidence' => [
                        'source' => 'ollama ('.$model.')',
                        'confidence' => 0.95,
                    ],
                ];
             }
            }
        } catch (\Exception $e) {
            Log::info('Ollama offline/unreachable, fallback to SmartDesk local heuristics: '.$e->getMessage());
        }

        return $this->heuristicFallback($title, $description, $categories);;
    }

    protected function heuristicFallback(string $title, string $description, array $categories): array
    {
        $text = strtolower($title.' '.$description);

        $category = 'Jaringan & Wi-Fi';
        $priority = 'medium';
        $suggestion = "1. Pastikan koneksi fisik dan restart perangkat terkait.\n2. Verifikasi hak akses dan status server internal.\n3. Hubungi admin sistem jika kendala berlanjut.";
        $summary = 'Laporan gangguan teknis perangkat kerja.';

        if (str_contains($text, 'wifi') || str_contains($text, 'wi-fi') || str_contains($text, 'jaringan') || str_contains($text, 'internet') || str_contains($text, 'koneksi') || str_contains($text, 'lan')) {
            $category = 'Jaringan & Wi-Fi';
            $priority = str_contains($text, 'mati') || str_contains($text, 'semua') ? 'high' : 'medium';
            $summary = 'Kendala konektivitas jaringan atau akses titik Wi-Fi.';
            $suggestion = "1. Jalankan `ipconfig /flushdns` dan renew IP address perangkat.\n2. Uji ping ke gateway default dan DNS 1.1.1.1.\n3. Periksa status Access Point atau port switch lantai setempat.";
        } elseif (str_contains($text, 'phishing') || str_contains($text, 'mencurigakan') || str_contains($text, 'hacker') || str_contains($text, 'ransomware') || str_contains($text, 'transfer') || str_contains($text, 'penipuan')) {
            $category = 'Keamanan & Email Phishing';
            $priority = 'high';
            $summary = 'Potensi ancaman keamanan informasi atau email rekayasa sosial (phishing).';
            $suggestion = "1. Jangan klik tautan atau lampiran apa pun pada pesan tersebut.\n2. Lakukan karantina email pengirim dan periksa log mail gateway.\n3. Cek apakah ada kredensial yang sempat diinput pada form eksternal.";
        } elseif (str_contains($text, 'password') || str_contains($text, 'login') || str_contains($text, 'erp') || str_contains($text, 'sap') || str_contains($text, 'terkunci') || str_contains($text, 'akun') || str_contains($text, 'mfa')) {
            $category = 'Software & Akun ERP';
            $priority = str_contains($text, 'closing') || str_contains($text, 'urgent') ? 'critical' : 'high';
            $summary = 'Kegagalan otentikasi akun atau pemblokiran login sistem aplikasi.';
            $suggestion = "1. Validasi identitas pengguna dengan nomor induk karyawan terdaftar.\n2. Lakukan reset token MFA atau unlock akun di Active Directory / IAM.\n3. Minta pengguna login ulang dengan browser mode incognito.";
        } elseif (str_contains($text, 'laptop') || str_contains($text, 'monitor') || str_contains($text, 'printer') || str_contains($text, 'rusak') || str_contains($text, 'mati total') || str_contains($text, 'hardware')) {
            $category = 'Hardware & Laptop';
            $priority = 'medium';
            $summary = 'Malafungsi perangkat keras fisik atau periferal workstation.';
            $suggestion = "1. Periksa kabel adaptor daya, port USB/HDMI, dan soket listrik.\n2. Coba sambungkan periferal ke port atau unit kerja lain untuk isolasi masalah.\n3. Jadwalkan inspeksi fisik oleh tim teknisi hardware.";
        }

        // Validate category exists in database
        if (! in_array($category, $categories) && ! empty($categories)) {
            $category = $categories[0];
        }

        return [
            'summary' => $summary,
            'suggested_category' => $category,
            'suggested_priority' => $priority,
            'suggestion' => $suggestion,
            'confidence' => [
                'source' => 'SmartDesk AI Heuristic Engine (Ollama Standby)',
                'confidence' => 0.88,
            ],
        ];
    }
}



