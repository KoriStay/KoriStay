<script setup lang="ts">
import { Plus } from '@lucide/vue'

const questions = [
  {
    question: 'Bagaimana cara mulai menggunakan KoriStay?',
    answer:
      'Saat ini akses tersedia melalui undangan. Jika belum punya akun, daftar dengan alamat email yang menerima undangan, lalu verifikasi email Anda. Setelah masuk, buka tautan undangan untuk bergabung.',
  },
  {
    question: 'Bisakah satu akun mengelola beberapa villa?',
    answer:
      'Bisa. Anda dapat mengelola beberapa properti dalam satu bisnis sesuai batas paket. Jika Anda bergabung dengan bisnis lain, cukup pindah workspace dengan akun yang sama.',
  },
  {
    question: 'Apa bedanya properti dan unit?',
    answer:
      'Properti adalah lokasi yang Anda kelola. Unit adalah tempat menginap yang bisa dipesan secara terpisah. Misalnya, satu kompleks dengan tiga villa yang disewakan masing-masing dihitung sebagai satu properti dan tiga unit.',
  },
  {
    question: 'Apakah staf bisa melihat semua properti?',
    answer:
      'Pemilik menentukan peran dan akses setiap staf. Misalnya, staf housekeeping yang hanya ditugaskan di Villa Taman tidak bisa melihat data Villa Teluk.',
  },
  {
    question: 'Apakah ada komisi untuk pemesanan langsung?',
    answer:
      'KoriStay tidak mengambil komisi untuk pesanan tamu yang datang langsung melalui website villa. Jika tamu membayar secara online, penyedia pembayaran dapat mengenakan biaya transaksi kepada villa.',
  },
  {
    question: 'Bagaimana cara menghitung biaya langganan?',
    answer:
      'Harga tetap selama jumlah properti, unit, dan staf masih dalam batas paket. Paket tahunan memberi akses 12 bulan dengan biaya setara 10 bulan. Misalnya, Starter seharga Rp149.000 per bulan atau Rp1.490.000 per tahun.',
  },
]
</script>

<template>
  <section class="faq" aria-labelledby="faq-title">
    <div>
      <div class="ks-eyebrow">FAQ</div>
      <h2 id="faq-title" class="ks-title">Pertanyaan umum.</h2>
    </div>
    <div class="questions">
      <details v-for="item in questions" :key="item.question">
        <summary>
          {{ item.question }}<span><Plus :size="18" aria-hidden="true" /></span>
        </summary>
        <p>{{ item.answer }}</p>
      </details>
    </div>
  </section>
</template>

<style scoped>
.faq {
  display: grid;
  grid-template-columns: 1fr 2fr;
  gap: 6%;
  padding: var(--ks-section) 4%;
}
.ks-title {
  max-width: 11ch;
  margin-bottom: 0;
}
.questions {
  border-top: 1px solid var(--ks-line);
}
details {
  border-bottom: 1px solid var(--ks-line);
}
summary {
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 18px;
  list-style: none;
  padding: 20px 0;
  font-weight: 500;
  letter-spacing: -0.02em;
  font-size: clamp(15px, 1.25vw, 19px);
}
summary::-webkit-details-marker {
  display: none;
}
summary span {
  display: grid;
  place-items: center;
  border-radius: 50%;
  width: 32px;
  height: 32px;
  flex: none;
  background: var(--ks-sage);
  color: var(--green);
  transition:
    background var(--ks-motion),
    transform var(--ks-motion);
}
summary:hover span {
  background: var(--ks-lime);
}
details[open] summary {
  color: var(--green);
}
details[open] span {
  background: var(--green);
  color: white;
  transform: rotate(45deg);
}
p {
  color: var(--muted);
  line-height: 1.8;
  max-width: 70ch;
  font-size: var(--ks-body);
  padding: 0 46px 24px 0;
}
@media (max-width: 760px) {
  .faq {
    grid-template-columns: 100%;
    gap: 24px;
    padding-inline: 3%;
  }
  .ks-title {
    max-width: none;
  }
  summary {
    gap: 12px;
    padding: 16px 0;
  }
  p {
    padding-right: 0;
    font-size: 14px;
  }
}
</style>
