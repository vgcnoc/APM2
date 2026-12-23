<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeftIcon, ArrowUpRightIcon, SignalIcon, CheckIcon } from '@heroicons/vue/24/outline';
import AppLogo from '@/Components/AppLogo.vue';

const props = defineProps({ packages: Array, provider: Object, ppnPercent: Number });
const rupiah = (value) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Number(value || 0));
const subscribeUrl = (pkg) => `${props.provider.whatsapp}?text=${encodeURIComponent(`Halo, saya ingin berlangganan paket ${pkg.name} (${rupiah(pkg.current_price_including_ppn)} / ${pkg.active_period} ${pkg.active_period_unit}, sudah termasuk PPN ${props.ppnPercent}%). Mohon informasi cakupan dan biaya pemasangannya.`)}`;
</script>

<template>
    <Head title="Paket Internet" />
    <div class="catalog">
        <header class="catalog-header">
            <AppLogo context="navbar" white class="h-12 w-auto max-w-[200px]" />
            <Link href="/login" class="back-link"><ArrowLeftIcon /> Kembali ke Login</Link>
        </header>
        <main>
            <section class="intro">
                <span class="eyebrow"><SignalIcon /> {{ provider.name }}</span>
                <h1>Internet untuk kebutuhan Anda.</h1>
                <p>Pilih paket yang sesuai, lalu hubungi tim kami untuk memeriksa cakupan dan proses berlangganan.</p>
            </section>
            <section v-if="packages.length" class="package-grid" aria-label="Pilihan paket internet">
                <article v-for="pkg in packages" :key="pkg.id" class="package-card">
                    <div class="card-top"><SignalIcon /><span v-if="pkg.is_promo" class="promo">PROMO</span></div>
                    <h2>{{ pkg.name }}</h2>
                    <p v-if="pkg.description" class="description">{{ pkg.description }}</p>
                    <div class="pricing">
                        <del v-if="pkg.is_promo && pkg.price > pkg.current_price">{{ rupiah(pkg.price_including_ppn) }}</del>
                        <strong>{{ rupiah(pkg.current_price_including_ppn) }}</strong>
                        <span>/ {{ pkg.active_period }} {{ pkg.active_period_unit }}</span>
                        <span class="tax-note">Sudah termasuk PPN {{ ppnPercent }}%</span>
                    </div>
                    <ul>
                        <li><CheckIcon /> Kecepatan hingga {{ pkg.speed_mbps }} Mbps</li>
                        <li v-if="pkg.shared_device"><CheckIcon /> Maks. {{ pkg.shared_device }} perangkat bersamaan</li>
                    </ul>
                    <a v-if="provider.whatsapp" :href="subscribeUrl(pkg)" target="_blank" rel="noopener noreferrer" class="subscribe">Minat Berlangganan <ArrowUpRightIcon /></a>
                    <p v-else class="contact-note">Hubungi kantor layanan untuk berlangganan.</p>
                </article>
            </section>
            <section v-else class="empty-state">
                <SignalIcon /><h2>Paket akan segera tersedia.</h2>
                <p>Belum ada paket yang ditampilkan. Hubungi tim layanan untuk informasi berlangganan.</p>
                <a v-if="provider.whatsapp" :href="provider.whatsapp" target="_blank" rel="noopener noreferrer" class="subscribe">Hubungi Kami <ArrowUpRightIcon /></a>
            </section>
            <p class="disclaimer">Ketersediaan layanan mengikuti cakupan jaringan. Biaya pemasangan dan ketentuan lainnya dikonfirmasi oleh tim layanan sebelum pendaftaran.</p>
        </main>
        <footer>{{ provider.name }} <span v-if="provider.phone">&middot; {{ provider.phone }}</span></footer>
    </div>
</template>

<style scoped>
.catalog { min-height: 100vh; background: radial-gradient(ellipse at top left, #18314b, #091321 65%); color: #e4edf9; color-scheme: dark; }
.catalog-header { max-width: 1200px; margin: auto; padding: 28px 24px; display: flex; align-items: center; justify-content: space-between; gap: 24px; }
.back-link { display: inline-flex; align-items: center; gap: 8px; font-size: 12px; color: #b7c9dd; }
svg { width: 20px; height: 20px; flex-shrink: 0; }
main { max-width: 1152px; padding: 32px 24px 56px; margin: auto; }
.intro { max-width: 660px; margin: 0 auto 42px; text-align: center; }
.eyebrow { display: inline-flex; align-items: center; gap: 8px; color: #9ccce2; font-size: 12px; }
h1 { font-size: clamp(28px, 4vw, 42px); font-weight: 700; line-height: 1.2; margin: 18px 0; }
.intro p, .description, .empty-state p { color: #98a9bf; font-size: 13px; line-height: 1.8; }
.package-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 280px), 1fr)); gap: 22px; }
.package-card { display: flex; flex-direction: column; padding: 28px; border: 1px solid #abc9df26; border-radius: 20px; background: #142133; min-width: 0; overflow-wrap: anywhere; }
.card-top { display: flex; align-items: center; justify-content: space-between; color: #9ccce2; margin-bottom: 20px; }
.promo { background: #e9c39a18; color: #e9c39a; padding: 4px 9px; border-radius: 6px; font-size: 10px; font-weight: 700; }
h2 { font-size: 20px; font-weight: 700; margin-bottom: 10px; }
.description { white-space: pre-line; }
.pricing { display: flex; flex-direction: column; margin: 26px 0 22px; }
.pricing strong { font-size: 30px; font-weight: 700; letter-spacing: -.03em; }
.pricing span, del { color: #98a9bf; font-size: 12px; }
.pricing .tax-note { color: #8ed9b0; font-size: 11px; margin-top: 7px; }
ul { display: grid; gap: 12px; padding-bottom: 26px; font-size: 12px; color: #b7c9dd; }
li { display: flex; align-items: center; gap: 8px; }
li svg { color: #8ed9b0; width: 16px; height: 16px; }
.subscribe { display: flex; align-items: center; justify-content: center; gap: 10px; margin-top: auto; padding: 13px; border-radius: 10px; background: #a7d0df; color: #102335; font-weight: 700; font-size: 12px; }
.subscribe:hover { background: #c2e4f0; }
a:focus-visible { outline: 2px solid #a7d0df; outline-offset: 5px; }
.contact-note { margin-top: auto; color: #b7c9dd; font-size: 12px; }
.empty-state { text-align: center; border: 1px solid #abc9df26; border-radius: 20px; padding: 48px 24px; }
.empty-state > svg { margin: 0 auto 16px; width: 36px; height: 36px; color: #9ccce2; }
.empty-state .subscribe { max-width: 220px; margin: 24px auto 0; }
.disclaimer { margin: 28px auto 0; text-align: center; color: #98a9bf; font-size: 11px; line-height: 1.8; max-width: 700px; }
footer { text-align: center; padding: 20px 24px 28px; font-size: 11px; color: #98a9bf; }
@media (max-width: 480px) { .catalog-header { padding: 22px 20px; gap: 14px; } .back-link { font-size: 10px; } main { padding: 24px 20px 40px; } .package-card { padding: 24px; } }
</style>
