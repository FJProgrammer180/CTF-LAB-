<?php

declare(strict_types=1);

/**
 * Dataset challenge CTF CyberLab.
 *
 * CATATAN KEAMANAN
 * ----------------
 * - Flag TIDAK disimpan dalam bentuk plaintext. Yang tersimpan hanya
 *   hash SHA-256 dari flag yang sudah dinormalisasi (trim + buang spasi ganda).
 * - Server memverifikasi jawaban dengan hash_equals() terhadap hash tersebut.
 * - ID challenge di sini adalah sumber kebenaran untuk validasi submission,
 *   jadi browser tidak dapat mengirim challenge id sembarangan.
 *
 * Setiap challenge dapat diselesaikan hanya dengan informasi pada briefing
 * (decoding, analisis kode, atau pengetahuan keamanan dasar).
 *
 * Dihasilkan oleh tools/generate-challenges.php - jangan sunting manual
 * tanpa memperbarui hash flag.
 */

return [
    [
        'id'         => "crypto-rot13",
        'title'      => "Bisikan Caesar",
        'category'   => "crypto",
        'difficulty' => "easy",
        'points'     => 100,
        'xp'         => 120,
        'flag_hash'  => "5b96b5d1f2e81f20672cff9a34abd4c19758ab27e580c863300f814fe7e2e7a1",
        'summary'    => "Sandi geser klasik yang menyembunyikan sebuah flag.",
        'briefing'   => "Tim intel CyberLab menangkap transmisi berikut dari kanal radio lama.\nOperator menyebutnya \"geser tiga belas\".\n\n    PLOREYNO{pnrfne_fuvsg_frira}\n\nKembalikan pesan aslinya. Flag menggunakan format CYBERLAB{...}.",
        'hints'      => [
            "ROT13 memetakan A menjadi N, B menjadi O, dan seterusnya (geser 13).",
            "Geser 13 dua kali akan mengembalikan teks ke bentuk awal.",
        ],
    ],
    [
        'id'         => "crypto-base64",
        'title'      => "Paket Berlapis",
        'category'   => "crypto",
        'difficulty' => "easy",
        'points'     => 100,
        'xp'         => 120,
        'flag_hash'  => "650dffd86f021c197d2005c483a1c1d0eca4cc09ef249c3722252e9f3c190988",
        'summary'    => "Dua lapis encoding, satu flag.",
        'briefing'   => "Sebuah payload ditemukan di cache proxy. Payload ini di-encode dua kali\nmenggunakan Base64 standar:\n\n    UTFsQ1JWSk1RVUo3Wlc1amIyUnBibWRmYVhOZmJtOTBYMlZ1WTNKNWNIUnBiMjU5\n\nBuka lapisan-lapisannya untuk menemukan flag.",
        'hints'      => [
            "Base64 bukan enkripsi: cukup decode, tidak perlu kunci.",
            "Hasil decode pertama masih berupa teks Base64. Decode sekali lagi.",
        ],
    ],
    [
        'id'         => "crypto-hex",
        'title'      => "Jejak Heksadesimal",
        'category'   => "crypto",
        'difficulty' => "easy",
        'points'     => 90,
        'xp'         => 100,
        'flag_hash'  => "8b9e9c7c0c61c9d2153d073d8765a87f98b7c2c4880ed93a4e86aa94cdf6c981",
        'summary'    => "Byte demi byte menjadi karakter.",
        'briefing'   => "Log firmware perangkat IoT menyimpan potongan data berikut:\n\n    43594245524c41427b68657861646563696d616c5f747261696c7d\n\nSetiap dua digit mewakili satu byte ASCII. Terjemahkan menjadi teks.",
        'hints'      => [
            "43 = 'C', 59 = 'Y'. Pasangkan dua digit per karakter.",
            "Gunakan xxd -r -p atau decoder hex daring.",
        ],
    ],
    [
        'id'         => "crypto-jwt",
        'title'      => "Token Tanpa Tanda Tangan",
        'category'   => "crypto",
        'difficulty' => "medium",
        'points'     => 150,
        'xp'         => 180,
        'flag_hash'  => "97267ff85912aca509b96b7ff6ea68f71a7b7af6f67a77811ed640897935f3b7",
        'summary'    => "Membaca isi token JWT yang tidak ditandatangani.",
        'briefing'   => "Sebuah endpoint API menerima token berikut dan mempercayainya begitu saja\nkarena algoritmanya diset \"none\":\n\n    eyJhbGciOiAibm9uZSIsICJ0eXAiOiAiSldUIn0.eyJzdWIiOiI0ZG0xbiIsInJvbGUiOiJhZG1pbiIsImZsYWciOiJDWUJFUkxBQnthbGdfbm9uZV9ieXBhc3N9IiwiaWF0IjoxNzAwMDAwMDAwfQ.\n\nJWT terdiri dari tiga bagian yang dipisahkan titik: header.payload.signature.\nTemukan flag di dalam token (Base64URL).",
        'hints'      => [
            "Bagian kedua (payload) hanya di-encode Base64URL, bukan dienkripsi.",
            "Base64URL memakai '-' dan '_' serta tanpa padding '='.",
        ],
    ],
    [
        'id'         => "web-comment",
        'title'      => "Tersembunyi di Komentar",
        'category'   => "web",
        'difficulty' => "easy",
        'points'     => 100,
        'xp'         => 120,
        'flag_hash'  => "6fabbeb3bc3e19cb40ab5bd3d64a119cd11bc184111b76d9df593ca92a7735fa",
        'summary'    => "Developer yang buru-buru meninggalkan jejak di HTML.",
        'briefing'   => "Halaman login internal tertangkap sebagai berikut:\n\n    <div class=\"login-panel\">\n      <form action=\"/login\" method=\"post\">\n        <!-- TODO(dev): hapus flag debug sebelum deploy:\n             CYBERLAB{comment_never_lies} -->\n        <input type=\"text\" name=\"username\" autocomplete=\"off\">\n        <input type=\"password\" name=\"password\">\n      </form>\n    </div>\n\nAmbil flag dari sumber halaman tersebut.",
        'hints'      => [
            "Komentar HTML (<!-- ... -->) tetap terkirim ke browser.",
            "Lihat source halaman, bukan hanya hasil render.",
        ],
    ],
    [
        'id'         => "web-hashdump",
        'title'      => "Kebocoran Basis Data",
        'category'   => "web",
        'difficulty' => "medium",
        'points'     => 150,
        'xp'         => 180,
        'flag_hash'  => "3ee65a27eedb07af512370c47863da3d07870fdabe942e41ce82443ecc01ad6e",
        'summary'    => "Dump SQL dengan password yang di-hash tanpa salt.",
        'briefing'   => "Sebuah forum lama membocorkan dump tabel penggunanya:\n\n    INSERT INTO users (id, username, password) VALUES\n      (1, 'admin', '21232f297a57a5a743894a0e4a801fc3'),\n      (2, 'n0va',  '5f4dcc3b5aa765d61d8327deb882cf99');\n\nHash di atas adalah MD5 tanpa salt. Tentukan password milik user 'admin',\nlalu bungkus menjadi flag dengan format CYBERLAB{password}.",
        'hints'      => [
            "MD5 tidak bisa dibalik, tetapi password populer bisa dicari di database hash.",
            "Password admin tersebut hanya terdiri dari lima huruf dan sangat umum.",
        ],
    ],
    [
        'id'         => "web-idor",
        'title'      => "IDOR: Pintu Sebelah",
        'category'   => "web",
        'difficulty' => "medium",
        'points'     => 150,
        'xp'         => 180,
        'flag_hash'  => "539a2c8875705a61e44ff87ca24495898a2d5ed7d935ddfa9d5033279d60d720",
        'summary'    => "Objek milik orang lain dapat diambil hanya dengan mengganti ID.",
        'briefing'   => "Kamu login sebagai user biasa dengan id 12. Endpoint profil mengembalikan:\n\n    GET /api/users/12/profile\n    200 OK\n    {\"id\":12,\"username\":\"k4i\",\"display_name\":\"Kai\"}\n\nKemudian kamu mencoba id lain dan mendapat respons berikut:\n\n    GET /api/users/1/profile\n    200 OK\n    {\"id\":1,\"username\":\"n0va\",\"api_key\":\n     \"43594245524c41427b69646f725f627265616b735f7468655f77616c6c7d\"}\n\nNilai api_key di-encode heksadesimal. Decode untuk mendapatkan flag.",
        'hints'      => [
            "Ini adalah contoh Insecure Direct Object Reference: server tidak memeriksa kepemilikan objek.",
            "Ubah pasangan hex menjadi ASCII (43 = C, 59 = Y, ...).",
        ],
    ],
    [
        'id'         => "forensics-exif",
        'title'      => "Metadata yang Bicara",
        'category'   => "forensics",
        'difficulty' => "medium",
        'points'     => 150,
        'xp'         => 180,
        'flag_hash'  => "952d60c4f051e220d6e26fbf72102f2b214fe7bd6e3bf8b235ce9fad27d81673",
        'summary'    => "Berkas gambar menyimpan lebih banyak dari yang terlihat.",
        'briefing'   => "Analisis metadata sebuah foto yang diunggah tersangka:\n\n    \$ exiftool bukti-01.jpg\n    File Name        : bukti-01.jpg\n    Camera Model     : Canon EOS 700D\n    GPS Latitude     : 6 deg 53' 23.64\" S\n    GPS Longitude    : 109 deg 40' 30.72\" E\n    Comment          : Q1lCRVJMQUJ7ZXhpZl9uZXZlcl9mb3JnZXRzfQ==\n    Software         : Adobe Photoshop 24.1\n\nField Comment di-encode Base64. Decode untuk memperoleh flag.",
        'hints'      => [
            "Base64 paling mudah dikenali dari akhiran '=' dan campuran huruf besar-kecil.",
            "Coba: echo 'Q1lCRVJMQUJ7...' | base64 -d",
        ],
    ],
    [
        'id'         => "forensics-pcap",
        'title'      => "Sungai Paket",
        'category'   => "forensics",
        'difficulty' => "hard",
        'points'     => 200,
        'xp'         => 250,
        'flag_hash'  => "ea1c78c78e236ed50653eac659833e3433edf71b424fc8424507b67e0a05b2b2",
        'summary'    => "Satu header HTTP di antara ribuan paket.",
        'briefing'   => "Tangkapan trafik mencurigakan menghasilkan potongan hexdump berikut.\nHanya satu permintaan HTTP yang memuat data sensitif:\n\n    0000  47 45 54 20 2f 61 64 6d  69 6e 2f 73 74 61 74 73  GET /admin/stats\n    0010  20 48 54 54 50 2f 31 2e  31 0d 0a 48 6f 73 74 3a   HTTP/1.1..Host:\n    0020  20 6c 61 62 2e 6c 6f 63  61 6c 0d 0a 55 73 65 72   lab.local..User\n    0030  2d 41 67 65 6e 74 3a 20  63 75 72 6c 2f 38 2e 35  -Agent: curl/8.5\n    0040  2e 30 0d 0a 41 63 63 65  70 74 3a 20 2a 2f 2a 0d  .0..Accept: */*.\n    0050  0a 58 2d 46 6c 61 67 3a  20 51 31 6c 43 52 56 4a  .X-Flag: Q1lCRVJ\n    0060  4d 51 55 4a 37 63 47 46  6a 61 32 56 30 63 31 39  MQUJ7cGFja2V0c19\n    0070  33 61 47 6c 7a 63 47 56  79 58 33 4e 6c 59 33 4a  3aGlzcGVyX3NlY3J\n    0080  6c 64 48 4e 39 0d 0a 58  2d 54 72 61 63 65 3a 20  ldHN9..X-Trace: \n    0090  39 66 32 63 0d 0a 0d 0a                           9f2c....\n\nHeader X-Flag berisi Base64 dari flag. Rekonstruksi teksnya lalu decode.",
        'hints'      => [
            "Kolom paling kanan pada hexdump adalah representasi ASCII dari byte di sebelahnya.",
            "Cari baris 'X-Flag:', lalu susun nilai Base64 (tanpa \\r\\n) dan decode.",
        ],
    ],
    [
        'id'         => "rev-xor",
        'title'      => "Kunci XOR",
        'category'   => "reversing",
        'difficulty' => "hard",
        'points'     => 220,
        'xp'         => 260,
        'flag_hash'  => "f0dae0efb1b1f81c2785e403510dbb428b6a17568c7e4e95b8fde8b6366fceed",
        'summary'    => "Rutin obfuscation sederhana dengan operasi XOR satu byte.",
        'briefing'   => "Sebuah binary melakukan verifikasi lisensi dengan rutin berikut:\n\n    #include <stdio.h>\n    int main(void) {\n        unsigned char enc[] = {0x33, 0x24, 0x39, 0x14, 0x22, 0x38, 0x14, 0x25, 0x24, 0x3f, 0x14, 0x28, 0x39, 0x32, 0x3b, 0x3f, 0x24};\n        for (unsigned i = 0; i < sizeof(enc); i++)\n            putchar(enc[i] ^ 0x4b);\n        putchar('\\n');\n        return 0;\n    }\n\nJalankan logika tersebut secara manual (atau tulis ulang) untuk memperoleh\nisi kurung kurawal flag, lalu bungkus: CYBERLAB{hasil}.",
        'hints'      => [
            "XOR bersifat simetris: a ^ k ^ k = a.",
            "Setiap byte di-XOR dengan 0x4B. Hasilnya berupa teks huruf kecil dan garis bawah.",
        ],
    ],
    [
        'id'         => "misc-binary",
        'title'      => "Bahasa Mesin",
        'category'   => "misc",
        'difficulty' => "easy",
        'points'     => 90,
        'xp'         => 100,
        'flag_hash'  => "11d82a254c08713941008997e02515ad02c9ac512ad026d1ddbaec47c328e751",
        'summary'    => "Delapan bit per karakter.",
        'briefing'   => "Firmware mengirim pesan dalam bentuk biner 8-bit:\n\n    01000011 01011001 01000010 01000101 01010010 01001100 01000001 01000010 01111011 01100010 01101001 01101110 01100001 01110010 01111001 01011111 01110011 01110000 01100101 01100001 01101011 01110011 01111101\n\nTerjemahkan setiap kelompok 8 bit menjadi karakter ASCII.",
        'hints'      => [
            "01000011 = 67 = 'C'.",
            "Gunakan Python: ''.join(chr(int(b,2)) for b in data.split()).",
        ],
    ],
    [
        'id'         => "misc-chain",
        'title'      => "Rantai Encoding",
        'category'   => "misc",
        'difficulty' => "hard",
        'points'     => 250,
        'xp'         => 300,
        'flag_hash'  => "a5ba1dfc2a0c120dec3d3e921adedcea34ca17d252af81a143d8cc42051c8939",
        'summary'    => "Tiga transformasi berlapis dengan urutan terbalik.",
        'briefing'   => "Sebuah string dihasilkan dengan urutan transformasi berikut pada flag:\n\n    1. balik urutan karakter flag (reverse)\n    2. encode Base64\n    3. terapkan ROT13 pada hasilnya\n\nHasil akhirnya:\n\n    sJIwozIcqTSjK2ElLKqypy9moz9cqTSgpz9zp25upaEsMTIhnJSbL3gPDHkFEHWMDj==\n\nBalik setiap langkah dengan urutan terbalik untuk memperoleh flag.",
        'hints'      => [
            "Mulai dari ROT13 (langkah terakhir) lalu Base64 decode, terakhir reverse.",
            "ROT13 diterapkan pada seluruh string Base64, termasuk angka? Tidak — angka tidak berubah.",
        ],
    ],
];
