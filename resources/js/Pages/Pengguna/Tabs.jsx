import TabNav from '@/Components/ui/TabNav';

export default function Tabs({ aktif }) {
    return (
        <TabNav
            tab={[
                { label: 'Akun pengguna', href: route('pengguna.index'), aktif: aktif === 'akun' },
                { label: 'Unit / Departemen', href: route('unit.index'), aktif: aktif === 'unit' },
                { label: 'Hak akses', href: route('hak-akses.index'), aktif: aktif === 'hak-akses' },
                { label: 'Log aktivitas', href: route('log-aktivitas.index'), aktif: aktif === 'log' },
            ]}
        />
    );
}
