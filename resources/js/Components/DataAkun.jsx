import { Award, Grid, Mail, MapPin, User } from 'react-feather';

const KOLOM = [
    { kunci: 'username', label: 'Username', icon: User },
    { kunci: 'divisi', label: 'Divisi', icon: Grid },
    { kunci: 'jabatan', label: 'Jabatan', icon: Award },
    { kunci: 'branch', label: 'Branch', icon: MapPin },
    { kunci: 'email', label: 'Email', icon: Mail },
];

/** Data akun dari PT MSS SSO, hanya ditampilkan (diubah lewat Admin SSO). */
export default function DataAkun({ akun }) {
    return (
        <dl className="profil-data">
            {KOLOM.map(({ kunci, label, icon: IconCmp }) => (
                <div key={kunci}>
                    <IconCmp />
                    <dt>{label}</dt>
                    <dd>{akun[kunci] || '-'}</dd>
                </div>
            ))}
        </dl>
    );
}
