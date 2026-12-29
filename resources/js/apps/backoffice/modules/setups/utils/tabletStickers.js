import QRCode from 'qrcode'

const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]))

/**
 * QR-stickers voor op de tablets (A4, 60 × 70 mm). Een medewerker scant ze met de staff-app of met de gewone
 * camera (…/staff/tablets/<id>) en zet de tablet op een game.
 */
export async function printTabletStickers(tablets) {
    // Meteen openen: na het maken van de codes zou de browser het venster blokkeren.
    const win = window.open('', '_blank', 'width=800,height=900')
    if (!win) throw new Error('De browser hield het printvenster tegen. Laat pop-ups toe voor PlayDrive.')
    const labels = await Promise.all(tablets.map(async (t) => {
        const src = await QRCode.toDataURL(`${window.location.origin}/staff/tablets/${t.id}`, { width: 600, margin: 1, errorCorrectionLevel: 'M' })
        return `<div class="label"><img src="${src}" alt=""><b>${esc(t.name || `Tablet ${t.id}`)}</b></div>`
    }))
    win.document.write(`<!DOCTYPE html><html><head><meta charset="utf-8"><title>Stickers tablets</title>
<style>
  @page { size: A4; margin: 12mm; }
  body { margin: 0; font-family: system-ui, sans-serif; display: flex; flex-wrap: wrap; align-content: flex-start; }
  .label { width: 60mm; height: 70mm; box-sizing: border-box; border: 0.2mm dashed #bbb; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 2mm; break-inside: avoid; }
  .label img { width: 48mm; height: 48mm; }
  .label b { font-size: 13pt; }
</style></head><body>${labels.join('')}<script>window.onload = () => { window.print(); }<\/script></body></html>`)
    win.document.close()
}
