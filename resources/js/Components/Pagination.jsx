import { Link } from '@inertiajs/react';

// Label paginasi Laravel ("&laquo; Previous" / "Next &raquo;") → panah
const labelHalaman = (l) => (l.includes('Previous') || l.includes('laquo') ? '‹' : l.includes('Next') || l.includes('raquo') ? '›' : l);

/** Paginasi tabel dari paginator Laravel; tidak tampil bila hanya satu halaman. */
export default function Pagination({ meta }) {
    if (meta.last_page <= 1) return null;
    return (
        <div className="d-flex flex-wrap align-items-center gap-2 mt-3">
            <small className="f-light">Menampilkan {meta.from}–{meta.to} dari {meta.total} data</small>
            <ul className="pagination pagination-primary pagination-sm mb-0 ms-auto">
                {meta.links.map((l, i) => (
                    <li key={i} className={`page-item ${l.active ? 'active' : ''} ${l.url ? '' : 'disabled'}`}>
                        {l.url
                            ? <Link href={l.url} preserveScroll preserveState className="page-link">{labelHalaman(l.label)}</Link>
                            : <span className="page-link">{labelHalaman(l.label)}</span>}
                    </li>
                ))}
            </ul>
        </div>
    );
}
