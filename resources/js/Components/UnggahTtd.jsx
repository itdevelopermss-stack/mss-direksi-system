import { useEffect, useRef, useState } from 'react';
import { AlertCircle, CheckCircle, PenTool, Upload, X } from 'react-feather';
import { periksaTtd } from '../lib/gambarProfil';

/**
 * Pilih file tanda tangan (PNG berlatar transparan) dengan pratinjau; dipakai di Lengkapi Profil & Pengaturan Akun.
 * form: useForm Inertia dengan kolom "ttd".
 */
export default function UnggahTtd({ form }) {
    const { data, setData, errors, setError, clearErrors } = form;
    const [preview, setPreview] = useState(null);
    const [memeriksa, setMemeriksa] = useState(false);
    const input = useRef(null);

    useEffect(() => {
        if (!data.ttd) {
            setPreview(null);
            return undefined;
        }
        const url = URL.createObjectURL(data.ttd);
        setPreview(url);

        return () => URL.revokeObjectURL(url);
    }, [data.ttd]);

    const pilih = async (file) => {
        if (!file) return;
        clearErrors('ttd');
        setMemeriksa(true);
        const pesan = await periksaTtd(file);
        setMemeriksa(false);
        if (input.current) input.current.value = '';
        setData('ttd', pesan ? null : file);
        if (pesan) setError('ttd', pesan);
    };

    return (
        <>
            {preview ? (
                <div className="ttd-pratinjau">
                    <img src={preview} alt="Pratinjau tanda tangan" />
                    <button type="button" className="ttd-hapus" onClick={() => setData('ttd', null)} aria-label="Batalkan pilihan tanda tangan"><X size={16} /></button>
                    <span className="ttd-ok"><CheckCircle size={14} /> Latar transparan</span>
                </div>
            ) : (
                <>
                    <input ref={input} id="ttd" type="file" accept="image/png" className="ttd-input visually-hidden" onChange={(e) => pilih(e.target.files?.[0])} />
                    <label
                        htmlFor="ttd"
                        className={`ttd-drop${errors.ttd ? ' galat' : ''}`}
                        onDragOver={(e) => e.preventDefault()}
                        onDrop={(e) => { e.preventDefault(); pilih(e.dataTransfer.files?.[0]); }}
                    >
                        {memeriksa ? <PenTool size={22} /> : <Upload size={22} />}
                        <span>{memeriksa ? 'Memeriksa gambar…' : 'Klik atau seret file PNG ke sini'}</span>
                        <small>PNG, latar transparan (sudah remove bg), maks. 2 MB</small>
                    </label>
                </>
            )}
            {errors.ttd && <small className="profil-galat" role="alert"><AlertCircle /> {errors.ttd}</small>}
        </>
    );
}
