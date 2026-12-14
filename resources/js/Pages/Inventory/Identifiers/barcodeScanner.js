import { BarcodeDetector, prepareZXingModule } from 'barcode-detector/ponyfill'
import wasmUrl from 'zxing-wasm/reader/zxing_reader.wasm?url'

// Das WebAssembly-Modul wird mit der Anwendung ausgeliefert statt vom CDN geladen.
prepareZXingModule({
    overrides: {
        locateFile: (path, prefix) => (path.endsWith('.wasm') ? wasmUrl : prefix + path),
    },
})

const FORMATS_BY_TYPE = {
    data_matrix: ['data_matrix'],
    qr_code: ['qr_code'],
    barcode: ['code_128', 'ean_13', 'code_39'],
}

/**
 * @param {string[]} types eingeschaltete Kennungsverfahren
 */
export function createBarcodeDetector(types) {
    const formats = types.flatMap((type) => FORMATS_BY_TYPE[type] ?? [])

    return new BarcodeDetector({ formats: formats.length ? formats : FORMATS_BY_TYPE.data_matrix })
}
