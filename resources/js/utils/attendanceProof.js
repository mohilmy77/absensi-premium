export const isIzinOrSakit = (rec) => {
    const st = (rec?.status || '').toLowerCase();
    return st.includes('izin') || st.includes('sakit');
};

export const getProofLabel = (rec) => {
    const st = (rec?.status || '').toLowerCase();
    if (st.includes('izin')) return 'Izin';
    if (st.includes('sakit')) return 'Sakit';
    return 'Masuk';
};

export const getProofButtonClass = (rec) => {
    const st = (rec?.status || '').toLowerCase();
    if (st.includes('izin')) return 'text-sky-700 hover:text-sky-800 bg-sky-50 hover:bg-sky-100 border-sky-200/90';
    if (st.includes('sakit')) return 'text-amber-700 hover:text-amber-800 bg-amber-50 hover:bg-amber-100 border-amber-200/90';
    return 'text-blue-700 hover:text-blue-800 bg-blue-50 hover:bg-blue-100 border-blue-200/90';
};

export const isPdfUrl = (url) => String(url || '').toLowerCase().split('?')[0].endsWith('.pdf');
