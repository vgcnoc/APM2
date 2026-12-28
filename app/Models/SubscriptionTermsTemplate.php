<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class SubscriptionTermsTemplate extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'type',
        'content',
        'requires_employee_signature',
        'requires_customer_signature',
        'is_active',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'requires_employee_signature' => 'boolean',
        'requires_customer_signature' => 'boolean',
        'is_active' => 'boolean',
    ];

    /**
     * Scope template aktif
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Relasi ke pembuat template
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Relasi ke pengubah template
     */
    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Relasi ke perjanjian yang menggunakan template ini
     */
    public function agreements()
    {
        return $this->hasMany(CustomerAgreement::class, 'terms_template_id');
    }

    /**
     * Render template dengan data customer aktual
     */
    public function renderContent(Customer $customer, ?User $employee = null): string
    {
        $customer->loadMissing(['package', 'areaModel']);

        $custCompany = $customer->company_id ? Company::findSafe((int) $customer->company_id) : null;
        $companyName = ($custCompany && !$custCompany->is_holding)
            ? ($custCompany->brand_name ?: $custCompany->name)
            : Setting::get('company_name', config('app.name', 'PT VIRUZS GLOBAL CONNECTION'));
        $packageName = $customer->package?->name ?? 'Paket Internet Standard';
        $packageSpeed = $customer->package?->speed_mbps ? ($customer->package->speed_mbps . ' Mbps') : ($customer->package?->speed ?? '-');
        $basePrice = (float) ($customer->base_amount ?: ($customer->package?->price ?? 0));
        $globalTaxPpn = (float) Setting::forCompany($customer->company_id ?: null, 'tax_ppn', '0');
        $taxPpn = (float) ($customer->tax_ppn ?? $globalTaxPpn);
        $priceWithTax = $basePrice;
        if ($taxPpn > 0 && !in_array($customer->service_status, ['gratis', 'free_home'], true)) {
            $raw = $basePrice * (1 + ($taxPpn / 100));
            $rounded = (int) round($raw);
            if (abs($rounded - round($rounded / 50) * 50) <= 1) {
                $priceWithTax = (int) (round($rounded / 50) * 50);
            } else {
                $priceWithTax = $rounded;
            }
        }
        $packagePrice = 'Rp ' . number_format($priceWithTax, 0, ',', '.');
        $rawInstallFee = $customer->installation_fee;
        if ($rawInstallFee === null && ($customer->psb_payment_status ?? '') !== 'free' && $customer->package?->installation_fee) {
            $rawInstallFee = $customer->package->installation_fee;
        }
        $installFeeVal = (float)($rawInstallFee ?? 0);
        $installFeeFormatted = 'Rp ' . number_format($installFeeVal, 0, ',', '.') . ',-';

        $clientAreaUrl = Setting::get('client_area_url');
        if (empty($clientAreaUrl)) {
            $host = request()->getHost();
            if ($host && $host !== 'localhost' && $host !== '127.0.0.1') {
                $clientAreaUrl = request()->getSchemeAndHttpHost();
            } else {
                $clientAreaUrl = config('app.url', 'https://bill.viruzs.my.id');
            }
        }
        $clientAreaUrl = rtrim($clientAreaUrl, '/');

        $employeeName = $employee?->name ?? auth()->user()?->name ?? 'Petugas Lapangan';
        $todayFormatted = Carbon::now()->translatedFormat('d F Y');
        $nikKtp = $customer->nik ?? $customer->identity_number ?? '-';

        $companyAddress = ($custCompany && !$custCompany->is_holding && !empty($custCompany->address))
            ? $custCompany->address
            : Setting::forCompany($customer->company_id ?: null, 'company_address', Setting::get('company_address', 'Kp Cilandak RT 02 / RW 02 Desa Sirnajaya Kecamatan Warungkiara Kabupaten Sukabumi 43362'));
        $companyPhone = ($custCompany && !$custCompany->is_holding && !empty($custCompany->phone))
            ? $custCompany->phone
            : Setting::forCompany($customer->company_id ?: null, 'company_phone', Setting::get('company_phone', '088976397034'));
        $companyEmail = ($custCompany && !$custCompany->is_holding && !empty($custCompany->email))
            ? $custCompany->email
            : Setting::forCompany($customer->company_id ?: null, 'company_email', Setting::get('company_email', 'helpdesk@viruzs.net'));
        $companyWebsite = Setting::forCompany($customer->company_id ?: null, 'company_website', Setting::get('company_website', 'viruzs.co.id'));

        $replacements = [
            '{nama_pelanggan}' => $customer->name ?? '-',
            '{nomor_layanan}' => $customer->customer_code ?? '-',
            '{id_pelanggan}' => $customer->customer_code ?? '-',
            '{nik_ktp}' => $nikKtp,
            '{nik}' => $nikKtp,
            '{telepon}' => $customer->phone ?? '-',
            '{email}' => $customer->email ?? '-',
            '{alamat}' => $customer->address ?? '-',
            '{area}' => $customer->areaModel?->name ?? $customer->area ?? '-',
            '{paket}' => $packageName,
            '{kecepatan}' => $packageSpeed,
            '{tarif}' => $packagePrice,
            '{biaya_pasang}' => $installFeeFormatted,
            '{biaya_registrasi}' => $installFeeFormatted,
            '{client_area_url}' => $clientAreaUrl,
            '{link_aplikasi}' => $clientAreaUrl,
            '{url_aplikasi}' => $clientAreaUrl,
            '{app_url}' => $clientAreaUrl,
            '{tanggal}' => $todayFormatted,
            '{perusahaan}' => $companyName,
            '{petugas}' => $employeeName,
            '{alamat_perusahaan}' => $companyAddress,
            '{telepon_perusahaan}' => $companyPhone,
            '{email_perusahaan}' => $companyEmail,
            '{web_perusahaan}' => $companyWebsite,
            '{website_perusahaan}' => $companyWebsite,
            // Fallback otomatis jika template tersimpan teks statis:
            'Jl.Perintis Kemerdekaan No.12A Kel.Sukamulya Kec.Cikembar Sukabumi' => $companyAddress,
            'Jl. Perintis Kemerdekaan No. 12A, Kel. Sukamulya, Kec. Cikembar, Kab. Sukabumi, Jawa Barat 43157' => $companyAddress,
            'Jl. Perintis Kemerdekaan No.12A Kel.Sukamulya Kec.Cikembar Sukabumi' => $companyAddress,
            '0266-250 8004 / 0889-7639-7034' => $companyPhone,
            'Rp 120,000,-' => $installFeeFormatted,
            'Rp 120.000,-' => $installFeeFormatted,
            'https://viruzs.rlradius.com' => $clientAreaUrl,
            'http://viruzs.rlradius.com' => $clientAreaUrl,
        ];

        return strtr($this->content, $replacements);
    }

    /**
     * Daftar token variabel yang didukung beserta label penjelasannya
     */
    public static function getSupportedTokens(): array
    {
        return [
            ['token' => '{nama_pelanggan}', 'label' => 'Nama Pelanggan', 'example' => 'Siti Fatimah'],
            ['token' => '{alamat}', 'label' => 'Alamat Pemasangan', 'example' => 'Kp. Sukamulya RT 01/02'],
            ['token' => '{nik_ktp}', 'label' => 'NIK KTP Pelanggan', 'example' => '3202xxxxxxxxxxxx'],
            ['token' => '{nomor_layanan}', 'label' => 'ID / Kode Pelanggan', 'example' => 'CUS-002568'],
            ['token' => '{id_pelanggan}', 'label' => 'ID Pelanggan (Alternatif)', 'example' => 'CUS-002568'],
            ['token' => '{telepon}', 'label' => 'Nomor WhatsApp / HP', 'example' => '085718293547'],
            ['token' => '{email}', 'label' => 'Email Pelanggan', 'example' => 'pelanggan@gmail.com'],
            ['token' => '{area}', 'label' => 'Area / Wilayah', 'example' => 'Wilayah BC 1'],
            ['token' => '{paket}', 'label' => 'Nama Paket Internet', 'example' => 'INTERNET HEBAT 20 MBPS'],
            ['token' => '{kecepatan}', 'label' => 'Kecepatan Paket', 'example' => '20 Mbps'],
            ['token' => '{tarif}', 'label' => 'Biaya Bulanan (Rp)', 'example' => 'Rp 130.000'],
            ['token' => '{biaya_pasang}', 'label' => 'Biaya Pasang Baru / Registrasi', 'example' => 'Rp 120.000,-'],
            ['token' => '{biaya_registrasi}', 'label' => 'Biaya Registrasi / Pasang Baru', 'example' => 'Rp 120.000,-'],
            ['token' => '{client_area_url}', 'label' => 'Link / URL Aplikasi Client Area', 'example' => 'https://bill.viruzs.my.id'],
            ['token' => '{link_aplikasi}', 'label' => 'Link Aplikasi Client Area (Alternatif)', 'example' => 'https://bill.viruzs.my.id'],
            ['token' => '{tanggal}', 'label' => 'Tanggal Penandatanganan', 'example' => '05 November 2026'],
            ['token' => '{perusahaan}', 'label' => 'Nama ISP / Perusahaan', 'example' => 'PT VIRUZS GLOBAL CONNECTION'],
            ['token' => '{petugas}', 'label' => 'Nama Petugas yang Bertugas', 'example' => 'Super Admin'],
            ['token' => '{alamat_perusahaan}', 'label' => 'Alamat Perusahaan (Pengaturan)', 'example' => 'Kp Cilandak RT 02 / RW 02 Desa Sirnajaya...'],
            ['token' => '{telepon_perusahaan}', 'label' => 'No Telepon/WA Perusahaan', 'example' => '088976397034'],
            ['token' => '{email_perusahaan}', 'label' => 'Email Perusahaan', 'example' => 'helpdesk@viruzs.net'],
            ['token' => '{website_perusahaan}', 'label' => 'Website Perusahaan', 'example' => 'viruzs.co.id'],
        ];
    }

    /**
     * Konten HTML standar resmi jika database belum memiliki template tersimpan.
     */
    public static function defaultContent(): string
    {
        return <<<'EOT'
<p>Yang bertanda tangan dibawah ini:</p>

<table style="width: 100%; margin-bottom: 8px; border-collapse: collapse;">
  <tr>
    <td style="width: 110px; font-weight: 600; vertical-align: top; padding: 2px 0;">Nama</td>
    <td style="width: 15px; vertical-align: top; padding: 2px 0;">:</td>
    <td style="vertical-align: top; padding: 2px 0;"><strong>{perusahaan}</strong></td>
  </tr>
  <tr>
    <td style="font-weight: 600; vertical-align: top; padding: 2px 0;">Status</td>
    <td style="vertical-align: top; padding: 2px 0;">:</td>
    <td style="vertical-align: top; padding: 2px 0;">Penyedia Jasa Internet</td>
  </tr>
  <tr>
    <td style="font-weight: 600; vertical-align: top; padding: 2px 0;">Alamat</td>
    <td style="vertical-align: top; padding: 2px 0;">:</td>
    <td style="vertical-align: top; padding: 2px 0;">{alamat_perusahaan}</td>
  </tr>
</table>

<p>Disebut sebagai {perusahaan} (mewakili) <strong>PIHAK PERTAMA</strong>:</p>

<table style="width: 100%; margin-bottom: 8px; border-collapse: collapse;">
  <tr>
    <td style="width: 110px; font-weight: 600; vertical-align: top; padding: 2px 0;">Nama</td>
    <td style="width: 15px; vertical-align: top; padding: 2px 0;">:</td>
    <td style="vertical-align: top; padding: 2px 0;"><strong>{nama_pelanggan}</strong></td>
  </tr>
  <tr>
    <td style="font-weight: 600; vertical-align: top; padding: 2px 0;">Alamat</td>
    <td style="vertical-align: top; padding: 2px 0;">:</td>
    <td style="vertical-align: top; padding: 2px 0;">{alamat}</td>
  </tr>
  <tr>
    <td style="font-weight: 600; vertical-align: top; padding: 2px 0;">NIK KTP</td>
    <td style="vertical-align: top; padding: 2px 0;">:</td>
    <td style="vertical-align: top; padding: 2px 0;">{nik_ktp}</td>
  </tr>
</table>

<p>Disebut sebagai PELANGGAN <strong>PIHAK KEDUA</strong>.</p>

<p>Dengan ini menyatakan bahwa kedua belah pihak sepakat untuk bekerja sama dalam penyediaan dan penggunaan layanan internet dengan ketentuan sebagai berikut:</p>

<h3>Kewajiban Pihak Pertama (Penyedia Jasa Internet)</h3>
<ol>
  <li>
    <strong>Menyediakan Layanan Internet</strong><br>
    Pihak Pertama berkomitmen untuk menyediakan layanan internet dengan spesifikasi kecepatan Bandwidth Up To dan menyediakan alat untuk koneksi internet.
  </li>
  <li>
    <strong>Menjaga Kualitas Layanan</strong><br>
    Pihak Pertama bertanggung jawab untuk menjaga kualitas layanan internet agar sesuai dengan standar yang dijanjikan.
  </li>
  <li>
    <strong>Memberikan Dukungan Teknis</strong><br>
    Pihak Pertama akan memberikan dukungan teknis jika Pihak Kedua mengalami masalah dalam penggunaan layanan internet. Layanan dukungan ini dapat diakses melalui nomor kontak admin di grup pelanggan.
  </li>
  <li>
    <strong>Pemulihan Gangguan Layanan</strong><br>
    Pihak Pertama bertanggung jawab untuk segera memperbaiki dan memulihkan layanan internet jika terjadi gangguan teknis, sesuai dengan ketentuan waktu perbaikan yang wajar.
  </li>
</ol>

<h3>Syarat dan Ketentuan untuk Pelanggan</h3>
<ol>
  <li>Melakukan pembayaran registrasi sebesar {biaya_registrasi} (Jika tidak ada promo gratis pemasangan), ketika perangkat wifi sudah terpasang dan sudah dilakukan proses aktivasi. (Tidak diperkenankan membayar registrasi ketika booking atau survey).</li>
  <li>Minimal kontrak berlangganan selama 6 (enam) bulan. Apabila berhenti berlangganan dibawah 6 (enam) bulan maka harus membayar sisa waktunya.</li>
  <li>Perangkat WIFI seperti router/ONT dipinjamkan selama berlangganan.</li>
  <li>Pembayaran internet bulanan dapat dilakukan per-tanggal 1 dan jatuh tempo tanggal 15. Pada saat pelanggan tidak membayar melewati jatuh tempo, maka internet akan putus secara otomatis. Begitupun di bulan kedua pembayaran internet bulanan masih juga belum dilunasi, maka tunggakan menjadi 2 bulan dan seterusnya, meskipun internet di bulan ke-2 tidak terkoneksi/putus.</li>
  <li>Apabila 3 bulan masih menunggak maka alat akan dicabut kembali oleh pihak kami.</li>
  <li>Pelunasan otomatis silakan login ke Aplikasi Client Area: <a href="{client_area_url}" target="_blank" rel="noopener noreferrer">{client_area_url}</a>, login menggunakan No WhatsApp aktif pertama kali registrasi.</li>
</ol>

<h3>Penutup</h3>
<p>Dengan ini, kedua belah pihak menyatakan sepakat dengan kewajiban dan syarat ketentuan yang telah disebutkan di atas, dan berjanji untuk mematuhinya selama masa berlakunya layanan.</p>
EOT;
    }

    /**
     * Sanitasi HTML S&K secara ketat (whitelist tag & atribut aman saja) agar bebas XSS di portal pelanggan.
     */
    public static function sanitizeHtml(?string $html): string
    {
        $html = trim((string) $html);
        if ($html === '') {
            return '';
        }

        // Jika teks polos tanpa tag HTML, ubah newline menjadi paragraf aman
        if ($html === strip_tags($html)) {
            $paragraphs = preg_split("/\r\n\r\n|\n\n|\r\r/", $html) ?: [$html];
            $out = [];
            foreach ($paragraphs as $p) {
                $p = trim($p);
                if ($p !== '') {
                    $out[] = '<p>' . nl2br(e($p)) . '</p>';
                }
            }
            return implode("\n", $out);
        }

        $allowedTags = [
            'p', 'br', 'strong', 'b', 'em', 'i', 'u',
            'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
            'ul', 'ol', 'li',
            'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td',
            'blockquote', 'hr', 'span', 'div', 'a',
        ];
        $dropWithContent = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'svg', 'math', 'meta', 'link', 'base', 'noscript'];

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $prevUseInternal = libxml_use_internal_errors(true);
        $wrapped = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body><div id="__terms_root__">' . $html . '</div></body></html>';
        $dom->loadHTML('<?xml encoding="UTF-8">' . $wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prevUseInternal);

        $root = null;
        foreach ($dom->getElementsByTagName('div') as $div) {
            if ($div->getAttribute('id') === '__terms_root__') {
                $root = $div;
                break;
            }
        }
        if (!$root) {
            return '<p>' . nl2br(e(strip_tags($html))) . '</p>';
        }

        $cleanNode = function (\DOMNode $node) use (&$cleanNode, $allowedTags, $dropWithContent) {
            $children = [];
            foreach ($node->childNodes as $child) {
                $children[] = $child;
            }

            foreach ($children as $child) {
                if ($child instanceof \DOMComment) {
                    $node->removeChild($child);
                    continue;
                }

                if ($child instanceof \DOMElement) {
                    $tag = strtolower($child->tagName);

                    if (in_array($tag, $dropWithContent, true)) {
                        $node->removeChild($child);
                        continue;
                    }

                    // Bersihkan anak terlebih dahulu
                    $cleanNode($child);

                    if (!in_array($tag, $allowedTags, true)) {
                        // Unwrap: pindahkan anak yang aman ke parent lalu hapus elemen tak diizinkan
                        while ($child->firstChild) {
                            $node->insertBefore($child->firstChild, $child);
                        }
                        $node->removeChild($child);
                        continue;
                    }

                    // Bersihkan semua atribut kecuali whitelist aman
                    $attrsToRemove = [];
                    if ($child->hasAttributes()) {
                        foreach ($child->attributes as $attr) {
                            $attrName = strtolower($attr->nodeName);
                            if ($tag === 'a' && $attrName === 'href') {
                                continue;
                            }
                            if (in_array($tag, ['td', 'th'], true) && in_array($attrName, ['colspan', 'rowspan'], true)) {
                                continue;
                            }
                            $attrsToRemove[] = $attr->nodeName;
                        }
                    }
                    foreach ($attrsToRemove as $attrName) {
                        $child->removeAttribute($attrName);
                    }

                    if ($tag === 'a') {
                        $href = trim((string) $child->getAttribute('href'));
                        $isSafeHref = preg_match('/^(https?:\/\/|mailto:|tel:|\/(?!\/))/i', $href) === 1;
                        if (!$isSafeHref) {
                            $child->removeAttribute('href');
                        } else {
                            $child->setAttribute('target', '_blank');
                            $child->setAttribute('rel', 'noopener noreferrer');
                        }
                    }
                }
            }
        };

        $cleanNode($root);

        $result = '';
        foreach ($root->childNodes as $child) {
            $result .= $dom->saveHTML($child);
        }

        return trim($result);
    }
}

