// Isi Syarat dan Ketentuan (teks statis, hanya FE).
const SECTIONS = [
  {
    title: "Ketentuan Umum",
    paragraphs: [
      "Dengan mendaftar dan menggunakan platform ESPORTIFY, pengguna dianggap telah membaca, memahami, dan menyetujui seluruh aturan yang berlaku. Setiap pengguna wajib memberikan informasi akun yang akurat, menjaga kerahasiaan kata sandi, serta bertanggung jawab penuh atas seluruh aktivitas yang dilakukan melalui akun masing-masing.",
      "Platform ini hanya diperuntukkan bagi individu dan organisasi yang berkomitmen untuk berpartisipasi secara sah dalam ekosistem kompetisi esports. Pengguna dilarang membuat akun ganda atau menggunakan identitas palsu untuk memanipulasi hasil turnamen maupun peringkat kompetitif.",
      "ESPORTIFY berhak memperbarui, mengubah, atau menyesuaikan Syarat dan Ketentuan ini sewaktu-waktu sesuai kebutuhan operasional dan regulasi yang berlaku. Perubahan akan diumumkan melalui platform dan berlaku efektif sejak tanggal pembaruan.",
    ],
  },
  {
    title: "Aturan Konten",
    paragraphs: [
      "Seluruh pengguna wajib menjaga etika komunikasi dan sportivitas selama berada di dalam ekosistem ESPORTIFY, baik pada profil akun, nama tim, maupun ruang diskusi turnamen.",
    ],
    bullets: [
      "Dilarang mengunggah atau membagikan konten yang mengandung ujaran kebencian, pelecehan, perundungan, diskriminasi SARA, atau ancaman terhadap pengguna lain.",
      "Dilarang menyebarkan materi penipuan, tautan berbahaya (phishing/malware), spam, atau promosi komersial tanpa izin resmi dari pihak ESPORTIFY.",
      "Nama pengguna, nama tim, logo, dan avatar tidak boleh mengandung unsur pornografi, kekerasan ekstrem, atau pelanggaran hak cipta pihak ketiga.",
    ],
  },
  {
    title: "Pelaporan",
    paragraphs: [
      "Setiap pengguna berhak melaporkan pelanggaran aturan, dugaan kecurangan dalam pertandingan, atau perilaku tidak sportif melalui fitur pelaporan resmi yang tersedia di platform.",
      "Setiap laporan yang diajukan wajib disertai dengan kronologi yang jelas serta bukti pendukung yang valid, seperti tangkapan layar, rekaman pertandingan, atau tautan terkait, agar tim moderasi dapat melakukan peninjauan secara objektif.",
      "Laporan palsu atau penyalahgunaan fitur pelaporan untuk merugikan pemain atau tim lain tanpa dasar yang kuat akan dianggap sebagai pelanggaran dan dapat dikenakan sanksi.",
    ],
  },
  {
    title: "Sanksi",
    paragraphs: [
      "Pelanggaran terhadap Syarat dan Ketentuan akan dikenakan sanksi bertahap sesuai tingkat pelanggaran yang dilakukan:",
    ],
    tiers: [
      [
        "Peringatan",
        "Teguran resmi tertulis untuk pelanggaran ringan pertama kali.",
      ],
      ["Suspend 7 hari", "Pembekuan akses sementara selama 7 hari kalender."],
      [
        "Suspend 30 hari",
        "Pembekuan akses lanjutan selama 30 hari untuk pelanggaran berulang atau sedang.",
      ],
      [
        "Suspend permanen",
        "Pemblokiran akun secara permanen untuk pelanggaran berat atau kecurangan fatal.",
      ],
    ],
  },
  {
    title: "Banding",
    paragraphs: [
      "Pengguna yang merasa sanksi yang diberikan tidak sesuai atau terjadi kekeliruan dapat mengajukan banding melalui formulir resmi yang ditujukan kepada Admin Platform.",
      "Pengajuan banding wajib menyertakan penjelasan kronologi kejadian secara lengkap serta bukti pendukung yang relevan untuk dilakukan peninjauan ulang secara menyeluruh oleh tim terkait.",
      "Keputusan akhir dari Admin Platform setelah proses peninjauan banding bersifat final dan mengikat bagi seluruh pihak yang terlibat.",
    ],
  },
];

// "Admin Platform" disorot biru
const rich = (text) =>
  text.split("Admin Platform").flatMap((part, i, arr) =>
    i < arr.length - 1
      ? [
          part,
          <b key={i} className="tc-em">
            Admin Platform
          </b>,
        ]
      : [part],
  );

function TermsContent() {
  return (
    <>
      {SECTIONS.map((s, i) => (
        <section key={s.title} className="tc-sec">
          <h3>
            <span>{i + 1}.</span> {s.title}
          </h3>
          {s.paragraphs.map((p) => (
            <p key={p}>{rich(p)}</p>
          ))}
          {s.bullets && (
            <div className="tc-list">
              {s.bullets.map((b) => (
                <p key={b}>{b}</p>
              ))}
            </div>
          )}
          {s.tiers && (
            <ul className="tc-tiers">
              {s.tiers.map(([term, desc]) => (
                <li key={term}>
                  <i aria-hidden="true" />
                  <span>
                    <b>{term}</b> — {desc}
                  </span>
                </li>
              ))}
            </ul>
          )}
        </section>
      ))}
    </>
  );
}

export default TermsContent;
