# AI-LOG

Catatan pemakaian AI untuk projectt-be. Hanya data dummy/fixture (tanpa data asli/kredensial).

## Entry 1
- **Tanggal:** 2026-12-10
- **Tool:** OpenCode (agent)
- **Branch/PR:** `feat/cache` (PR #3), `feat/be-13-movement-history` (PR #4), `feat/be-14-low-stock` (PR #5)
- **Prompt (ringkas, sesuai permintaan user):**
  - "analyze codebase and tick the ticket document, make commit carefully..."
  - "bentar jangan di-commit dulu..." (koreksi RBAC movement history)
  - "sesuai yg ada di @docs/rbac.md , terapkan semua yang relevan dengan branch ini dulu lalu commit kecil kecil dulu"
  - "buatin PR untuk branch ini ke main"
  - "buat branch baru untuk implementasi @docs/rbac.md dan lanjutin implementasi @docs/tickets.md"
  - "uncommit terus commit lagi karena bagian BE-01... udah"
  - "okay sekarang push + buat PR"
- **Output AI yang dipakai:** draft perubahan kode/ticket/PR body (lihat diff commit dan PR #3/#4/#5). Output tidak dianggap benar sebelum dicek.
- **Yang saya cek sendiri:** membaca diff/file terkait, menjalankan `vendor/bin/pint --dirty --format agent`, menjalankan `php artisan test --compact` (hasil PASS tercatat di PR/percakapan), cek `git status`/`git log`.
- **Yang saya ubah/tolak:** membatasi commit jadi kecil per concern; membatalkan commit saat diminta; menyesuaikan RBAC movement history ke `auditor,manager` sesuai `docs/rbac.md` (bukan auditor-only); menolak menandai item manual yang belum diverifikasi.

## Catatan
- Entri ini ringkasan faktual; detail prompt/output lengkap ada di riwayat sesi tool.
