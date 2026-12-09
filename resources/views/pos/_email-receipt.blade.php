{{-- Kirim struk lewat email. Panggil openEmailReceipt(idTransaksi, emailAwal). --}}
<div class="modal-overlay" id="emailReceiptModal" style="z-index:1100">
    <div class="modal" style="max-width:420px;width:92%">
        <div class="modal-header">
            <div class="modal-title"><i class="fas fa-envelope"></i> Kirim Struk via Email</div>
        </div>
        <div class="modal-body">
            <label for="emailReceiptTo" style="display:block;font-size:13px;font-weight:700;margin-bottom:6px">Alamat email pelanggan</label>
            <input type="email" id="emailReceiptTo" class="form-control" placeholder="nama@email.com" autocomplete="off"
                style="width:100%;padding:10px 12px;border:2px solid var(--border);border-radius:8px;font-size:15px"
                onkeydown="if(event.key==='Enter'){event.preventDefault();sendEmailReceipt();}">
            <div id="emailReceiptMsg" style="font-size:13px;margin-top:10px;min-height:18px"></div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-ghost" onclick="closeEmailReceipt()">Batal</button>
            <button type="button" class="btn btn-primary" id="emailReceiptBtn" onclick="sendEmailReceipt()"><i class="fas fa-paper-plane"></i> Kirim</button>
        </div>
    </div>
</div>
<script>
let emailReceiptTxId = null;

function openEmailReceipt(txId, defaultEmail) {
    if (!txId) return;
    emailReceiptTxId = txId;
    const input = document.getElementById('emailReceiptTo');
    input.value = defaultEmail || '';
    document.getElementById('emailReceiptMsg').textContent = '';
    document.getElementById('emailReceiptModal').classList.add('show');
    setTimeout(() => input.focus(), 50);
}

function closeEmailReceipt() {
    document.getElementById('emailReceiptModal').classList.remove('show');
}

async function sendEmailReceipt() {
    const input = document.getElementById('emailReceiptTo');
    const msg   = document.getElementById('emailReceiptMsg');
    const btn   = document.getElementById('emailReceiptBtn');
    const email = input.value.trim();

    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        msg.style.color = 'var(--red, #c5221f)';
        msg.textContent = 'Isi alamat email yang benar.';
        input.focus();
        return;
    }

    const label = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Mengirim...';
    msg.style.color = 'var(--text3, #666)';
    msg.textContent = 'Mengirim struk...';

    try {
        const resp = await fetch(`{{ url('pos/email-receipt') }}/${emailReceiptTxId}`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify({ email }),
        });
        const data = await resp.json().catch(() => ({}));

        if (resp.ok && data.success) {
            msg.style.color = 'var(--green, #188038)';
            msg.textContent = data.message || 'Struk terkirim.';
            setTimeout(closeEmailReceipt, 1500);
        } else {
            msg.style.color = 'var(--red, #c5221f)';
            msg.textContent = data.message || 'Struk gagal dikirim.';
        }
    } catch (e) {
        msg.style.color = 'var(--red, #c5221f)';
        msg.textContent = 'Tidak bisa menghubungi server. Periksa koneksi.';
    } finally {
        btn.disabled = false;
        btn.innerHTML = label;
    }
}
</script>
