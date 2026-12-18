import { useState } from 'react';
import { Inbox } from 'react-feather';
import { inisial } from '../lib/format';

export function StatCard({ title, value, sub, icon: IconCmp, color = 'primary' }) {
    return (
        <div className="card stat-card small-widget mb-4">
            <div className="card-body d-flex align-items-center gap-3">
                <div className={`stat-icon bg-light-${color} font-${color}`}>{IconCmp && <IconCmp size={22} />}</div>
                <div className="flex-grow-1 min-w-0">
                    <span className="f-light">{title}</span>
                    <h4 className="mb-0 mt-1 text-truncate">{value}</h4>
                    {sub && <small className="f-light">{sub}</small>}
                </div>
            </div>
        </div>
    );
}

/** Foto profil (src), atau inisial nama bila belum ada foto / fotonya gagal dimuat. */
export function Avatar({ name = '', src = null, size = 37 }) {
    const [gagal, setGagal] = useState(null);
    if (src && gagal !== src) {
        return <img src={src} alt="" className="rounded-circle flex-shrink-0" style={{ width: size, height: size, objectFit: 'cover' }} onError={() => setGagal(src)} />;
    }

    const initials = inisial(name);
    return (
        <span className="bg-primary text-white rounded-circle d-inline-flex align-items-center justify-content-center flex-shrink-0" style={{ width: size, height: size, fontSize: size * 0.4, fontWeight: 600 }}>
            {initials}
        </span>
    );
}

export function EmptyState({ text = 'Belum ada data', children }) {
    return (
        <div className="text-center py-5 f-light">
            <Inbox size={40} className="mb-2" />
            <p className="mb-2">{text}</p>
            {children}
        </div>
    );
}
