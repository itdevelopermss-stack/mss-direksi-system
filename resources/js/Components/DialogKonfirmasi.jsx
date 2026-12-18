import { useEffect, useRef, useState } from 'react';
import { AlertTriangle, CheckCircle, HelpCircle, Trash2 } from 'react-feather';
import { Modal, ModalBody } from 'reactstrap';

const IKON = { danger: Trash2, success: CheckCircle, warning: AlertTriangle, primary: HelpCircle };

/**
 * Dialog konfirmasi di tengah layar, pengganti window.confirm. Dipasang sekali di AppLayout; dibuka lewat
 * konfirmasi() di lib/ui.js yang mengembalikan Promise<boolean> (true = Ya, false = Batal / ditutup).
 */
export default function DialogKonfirmasi() {
    const [dialog, setDialog] = useState(null);
    const [terbuka, setTerbuka] = useState(false);
    const jawab = useRef(null);

    useEffect(() => {
        const buka = (e) => {
            // Dialog sebelumnya yang belum dijawab dianggap Batal
            jawab.current?.(false);
            jawab.current = e.detail.resolve;
            setDialog(e.detail);
            setTerbuka(true);
        };
        window.addEventListener('app:konfirmasi', buka);
        return () => window.removeEventListener('app:konfirmasi', buka);
    }, []);

    const tutup = (hasil) => {
        jawab.current?.(hasil);
        jawab.current = null;
        setTerbuka(false);
    };

    if (!dialog) return null;
    const warna = dialog.warna ?? 'primary';
    const Ikon = IKON[warna] ?? HelpCircle;

    return (
        <Modal isOpen={terbuka} toggle={() => tutup(false)} centered className="dialog-konfirmasi" onClosed={() => setDialog(null)} returnFocusAfterClose>
            <ModalBody className="text-center px-4 pt-4 pb-4">
                <span className={`dialog-konfirmasi-ikon is-${warna}`}><Ikon size={28} /></span>
                <h5 className="mt-3 mb-2">{dialog.judul ?? 'Konfirmasi'}</h5>
                <p className="f-light mb-4" style={{ whiteSpace: 'pre-line' }}>{dialog.pesan}</p>
                <div className="d-flex justify-content-center gap-2">
                    <button type="button" className="btn btn-light px-4" onClick={() => tutup(false)}>{dialog.batal ?? 'Batal'}</button>
                    <button type="button" className={`btn btn-${warna} px-4`} onClick={() => tutup(true)} autoFocus>{dialog.label ?? 'Ya, Lanjutkan'}</button>
                </div>
            </ModalBody>
        </Modal>
    );
}
