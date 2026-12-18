import { useEffect, useRef, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { AlertCircle, Camera, Edit2, Trash2 } from 'react-feather';
import DataAkun from '../../Components/DataAkun';
import PageHeader from '../../Components/PageHeader';
import UnggahTtd from '../../Components/UnggahTtd';
import { Avatar } from '../../Components/ui';
import { siapkanFoto } from '../../lib/gambarProfil';
import { notify } from '../../lib/ui';
import '../../../css/profil.css';

/**
 * Pengaturan Akun: data dari PT MSS SSO hanya ditampilkan; yang bisa diubah hanya foto profil & tanda tangan. Keduanya
 * tersimpan di SSO, jadi perubahan di sini berlaku di semua aplikasi MSS.
 */
export default function PengaturanAkun({ akun, ttdUrl }) {
    return (
        <>
            <PageHeader title="Pengaturan Akun" />
            <div className="container-fluid">
                <div className="row akun">
                    <div className="col-lg-4"><KartuFoto akun={akun} /></div>
                    <div className="col-lg-8">
                        <div className="card">
                            <div className="card-body">
                                <h5 className="akun-judul">Data Akun</h5>
                                <small className="profil-hint">Diambil dari akun PT MSS SSO dan tidak bisa diubah di sini. Jika ada yang salah, hubungi Admin SSO.</small>
                                <DataAkun akun={akun} />
                            </div>
                        </div>
                    </div>
                    <div className="col-12"><KartuTtd ttdUrl={ttdUrl} /></div>
                </div>
            </div>
        </>
    );
}

function KartuFoto({ akun }) {
    const { auth } = usePage().props;
    const { data, setData, post, processing, errors, setError, clearErrors } = useForm({ foto: null });
    const [preview, setPreview] = useState(null);
    const [menghapus, setMenghapus] = useState(false);
    const input = useRef(null);

    useEffect(() => {
        if (!data.foto) {
            setPreview(null);
            return undefined;
        }
        const url = URL.createObjectURL(data.foto);
        setPreview(url);

        return () => URL.revokeObjectURL(url);
    }, [data.foto]);

    const pilih = async (file) => {
        if (!file) return;
        clearErrors('foto');
        try {
            setData('foto', await siapkanFoto(file));
        } catch {
            setError('foto', 'Foto tidak bisa dibaca. Pakai file JPG, PNG, atau WEBP.');
        }
        if (input.current) input.current.value = '';
    };

    const simpan = () => post('/pengaturan-akun/foto', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            setData('foto', null);
            notify('Foto profil diperbarui.');
        },
    });

    const hapus = () => router.delete('/pengaturan-akun/foto', {
        preserveScroll: true,
        onStart: () => setMenghapus(true),
        onSuccess: () => notify('Foto profil dihapus.'),
        onError: (galat) => setError('foto', galat.foto),
        onFinish: () => setMenghapus(false),
    });

    return (
        <div className="card">
            <div className="card-body akun-foto">
                <span className="akun-foto-bingkai"><Avatar name={akun.username} src={preview ?? auth.user.foto} size={120} /></span>
                <h5>{akun.username}</h5>
                <p>{[akun.jabatan, akun.branch].filter(Boolean).join(' · ') || akun.divisi || '-'}</p>

                <input ref={input} type="file" accept="image/*" className="d-none" aria-label="Pilih foto profil" onChange={(e) => pilih(e.target.files?.[0])} />
                <div className="akun-aksi">
                    {data.foto ? (
                        <>
                            <button type="button" className="btn btn-primary" onClick={simpan} disabled={processing}>{processing ? 'Menyimpan…' : 'Simpan Foto'}</button>
                            <button type="button" className="btn btn-light" onClick={() => setData('foto', null)} disabled={processing}>Batal</button>
                        </>
                    ) : (
                        <>
                            <button type="button" className="btn btn-primary" onClick={() => input.current?.click()} disabled={menghapus}><Camera /> {auth.user.foto ? 'Ganti Foto' : 'Unggah Foto'}</button>
                            {auth.user.foto && <button type="button" className="btn btn-light" onClick={hapus} disabled={menghapus}><Trash2 /> Hapus</button>}
                        </>
                    )}
                </div>
                {errors.foto
                    ? <small className="profil-galat" role="alert"><AlertCircle /> {errors.foto}</small>
                    : <small className="profil-hint">Foto dipotong persegi dari tengah dan tampil di semua aplikasi MSS.</small>}
            </div>
        </div>
    );
}

function KartuTtd({ ttdUrl }) {
    const form = useForm({ ttd: null });
    const [mengganti, setMengganti] = useState(false);
    const [gagalMuat, setGagalMuat] = useState(null);

    const tutup = () => {
        form.reset();
        form.clearErrors();
        setMengganti(false);
    };

    const simpan = (e) => {
        e.preventDefault();
        form.post('/pengaturan-akun/ttd', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                tutup();
                notify('Tanda tangan diperbarui.');
            },
        });
    };

    return (
        <div className="card">
            <form className="card-body" onSubmit={simpan} noValidate>
                <h5 className="akun-judul">Tanda Tangan</h5>
                <small className="profil-hint">Dipakai di semua aplikasi MSS. Dokumen yang sudah terbit tetap memakai tanda tangan sebelumnya.</small>

                {mengganti ? <UnggahTtd form={form} /> : (
                    <div className="ttd-pratinjau">
                        {ttdUrl && gagalMuat !== ttdUrl
                            ? <img src={ttdUrl} alt="Tanda tangan Anda" onError={() => setGagalMuat(ttdUrl)} />
                            : <span className="akun-ttd-kosong">Tanda tangan belum bisa ditampilkan. Muat ulang halaman beberapa saat lagi.</span>}
                    </div>
                )}

                <div className="akun-aksi mt-3">
                    {mengganti ? (
                        <>
                            <button type="submit" className="btn btn-primary" disabled={form.processing || !form.data.ttd}>{form.processing ? 'Menyimpan…' : 'Simpan Tanda Tangan'}</button>
                            <button type="button" className="btn btn-light" onClick={tutup} disabled={form.processing}>Batal</button>
                        </>
                    ) : (
                        <button type="button" className="btn btn-primary" onClick={() => setMengganti(true)}><Edit2 /> Ganti Tanda Tangan</button>
                    )}
                </div>
            </form>
        </div>
    );
}
