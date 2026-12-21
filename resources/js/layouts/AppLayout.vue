<script setup lang="ts">
import Avatar from '@/components/Avatar.vue';
import type { SharedProps } from '@/types';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowLeftRight,
    BarChart3,
    Bell,
    Boxes,
    ClipboardCheck,
    FolderTree,
    LayoutDashboard,
    LogOut,
    Menu,
    PackageMinus,
    Plus,
    Settings2,
    ShoppingCart,
    Truck,
    Users,
    Warehouse,
    X,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { route } from 'ziggy-js';

const page = usePage<SharedProps>();
const user = computed(() => page.props.auth.user!);
const isAdmin = computed(() => user.value.role === 'admin');
const sidebarOpen = ref(false);

// Pesan sukses/gagal dari controller (session flash) tampil sebagai toast
const toast = ref<{ type: 'success' | 'error'; text: string } | null>(null);
let timer: ReturnType<typeof setTimeout>;
watch(
    () => page.props.flash,
    (flash) => {
        const text = flash.error ?? flash.success;
        if (!text) return;
        toast.value = { type: flash.error ? 'error' : 'success', text };
        clearTimeout(timer);
        timer = setTimeout(() => (toast.value = null), 4000);
    },
    { immediate: true, deep: true },
);

// Menu utama: semua peran boleh melihat, tombol aksi di tiap halaman menyesuaikan izin
// Mode demo (tanpa server) mengirim pesan lewat event ini, mis. saat unduhan tidak tersedia
const onDemoToast = (e: Event) => {
    toast.value = { type: 'error', text: (e as CustomEvent<string>).detail };
    clearTimeout(timer);
    timer = setTimeout(() => (toast.value = null), 4000);
};
onMounted(() => window.addEventListener('demo:toast', onDemoToast));
onBeforeUnmount(() => window.removeEventListener('demo:toast', onDemoToast));

const menu = computed(() => [
    { label: 'Dashboard', href: route('dashboard'), icon: LayoutDashboard, active: route().current('dashboard') },
    { label: 'Barang & Stok', href: route('products.index'), icon: Boxes, active: route().current('products.*') },
    { label: 'Purchase Order', href: route('purchase-orders.index'), icon: ShoppingCart, active: route().current('purchase-orders.*') },
    { label: 'Pemasok', href: route('suppliers.index'), icon: Truck, active: route().current('suppliers.*') },
]);
const warehouseMenu = computed(() => [
    { label: 'Pengeluaran Barang', href: route('issues.index'), icon: PackageMinus, active: route().current('issues.*') },
    { label: 'Transfer Gudang', href: route('transfers.index'), icon: ArrowLeftRight, active: route().current('transfers.*') },
    { label: 'Stock Opname', href: route('opnames.index'), icon: ClipboardCheck, active: route().current('opnames.*') },
]);
const adminMenu = computed(() =>
    isAdmin.value
        ? [
              { label: 'Laporan', href: route('reports.index'), icon: BarChart3, active: route().current('reports.*') },
              { label: 'Gudang', href: route('admin.warehouses.index'), icon: Warehouse, active: route().current('admin.warehouses.*') },
              { label: 'Kategori', href: route('admin.categories.index'), icon: FolderTree, active: route().current('admin.categories.*') },
              { label: 'Pengguna', href: route('admin.users.index'), icon: Users, active: route().current('admin.users.*') },
          ]
        : [],
);
const sections = computed(() => [
    { title: null, items: menu.value },
    { title: 'Gudang', items: warehouseMenu.value },
    { title: 'Manajer', items: adminMenu.value },
]);

// Tombol aksi cepat di atas menu, menyesuaikan pekerjaan utama tiap peran
const quickAction = computed(() =>
    user.value.role === 'warehouse' ? { label: 'Barang Keluar', href: route('issues.create') } : { label: 'Buat PO', href: route('purchase-orders.create') },
);

router.on('navigate', () => (sidebarOpen.value = false));
</script>

<template>
    <div class="min-h-screen lg:grid lg:grid-cols-[15.5rem_1fr]">
        <!-- Sidebar -->
        <aside
            class="fixed inset-y-0 left-0 z-40 flex w-62 flex-col bg-ink text-slate-300 transition-transform lg:sticky lg:top-0 lg:h-screen lg:w-auto lg:translate-x-0"
            :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
        >
            <div class="flex h-16 items-center gap-2.5 px-5">
                <span class="grid h-8 w-8 place-items-center rounded-lg bg-brand-600 text-white"><Warehouse class="h-4.5 w-4.5" /></span>
                <span class="font-semibold text-white">{{ page.props.app.name }}</span>
                <button class="ml-auto rounded p-1 lg:hidden" aria-label="Tutup menu" @click="sidebarOpen = false"><X class="h-5 w-5" /></button>
            </div>

            <div class="px-4 pb-2">
                <Link :href="quickAction.href" class="btn-primary w-full"><Plus class="h-4 w-4" /> {{ quickAction.label }}</Link>
            </div>

            <nav class="flex-1 space-y-6 overflow-y-auto px-3 py-4 text-sm" aria-label="Navigasi utama">
                <div v-for="section in sections.filter((x) => x.items.length)" :key="section.title ?? 'utama'">
                    <p v-if="section.title" class="px-3 pb-2 text-[11px] font-semibold tracking-wide text-slate-500 uppercase">{{ section.title }}</p>
                    <ul class="space-y-0.5">
                        <li v-for="item in section.items" :key="item.label">
                            <Link
                                :href="item.href"
                                class="flex items-center gap-3 rounded-lg px-3 py-2 transition"
                                :class="item.active ? 'bg-white/10 text-white' : 'hover:bg-white/5 hover:text-white'"
                            >
                                <component :is="item.icon" class="h-4.5 w-4.5" /> {{ item.label }}
                            </Link>
                        </li>
                    </ul>
                </div>
            </nav>

            <div class="border-t border-white/10 p-3">
                <Link :href="route('profile.edit')" class="flex items-center gap-3 rounded-lg p-2 hover:bg-white/5">
                    <Avatar :name="user.name" size="sm" :staff="user.role === 'admin'" />
                    <span class="min-w-0 text-sm">
                        <span class="block truncate font-medium text-white">{{ user.name }}</span>
                        <span class="block truncate text-xs text-slate-400">{{ user.role_label }}</span>
                    </span>
                    <Settings2 class="ml-auto h-4 w-4 text-slate-500" />
                </Link>
            </div>
        </aside>
        <div v-if="sidebarOpen" class="fixed inset-0 z-30 bg-slate-900/40 lg:hidden" @click="sidebarOpen = false" />

        <!-- Konten -->
        <div class="flex min-w-0 flex-col">
            <header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-slate-200 bg-white/90 px-4 backdrop-blur sm:px-6">
                <button class="rounded-md p-2 hover:bg-slate-100 lg:hidden" aria-label="Buka menu" @click="sidebarOpen = true"><Menu class="h-5 w-5" /></button>
                <div class="ml-auto flex items-center gap-1">
                    <Link :href="route('notifications.index')" class="relative rounded-full p-2 text-slate-600 hover:bg-slate-100" aria-label="Notifikasi">
                        <Bell class="h-5 w-5" />
                        <span
                            v-if="page.props.unreadNotifications"
                            class="absolute top-1 right-1 grid h-4 min-w-4 place-items-center rounded-full bg-red-600 px-1 text-[10px] font-semibold text-white"
                        >
                            {{ page.props.unreadNotifications > 9 ? '9+' : page.props.unreadNotifications }}
                        </span>
                    </Link>
                    <Link
                        :href="route('logout')"
                        method="post"
                        as="button"
                        class="flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm text-slate-600 hover:bg-slate-100"
                    >
                        <LogOut class="h-4 w-4" /> <span class="hidden sm:inline">Keluar</span>
                    </Link>
                </div>
            </header>

            <main class="mx-auto w-full max-w-7xl flex-1 p-4 sm:p-6 lg:p-8">
                <slot />
            </main>
        </div>

        <Transition enter-from-class="translate-y-2 opacity-0" leave-to-class="opacity-0" enter-active-class="transition" leave-active-class="transition">
            <div
                v-if="toast"
                role="status"
                class="fixed right-4 bottom-4 z-50 max-w-sm rounded-lg px-4 py-3 text-sm text-white shadow-lg"
                :class="toast.type === 'error' ? 'bg-red-600' : 'bg-ink'"
            >
                {{ toast.text }}
            </div>
        </Transition>
    </div>
</template>
