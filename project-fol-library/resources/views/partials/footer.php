<footer class="site-footer">
  <div class="site-footer-inner">
    <img class="site-footer-logo" src="/assets/images/logo.png" alt="Logo Khoa Văn học">
    <div class="site-footer-content">
      <h2>KHOA VĂN HỌC (TRƯỜNG ĐẠI HỌC KHOA HỌC XÃ HỘI VÀ NHÂN VĂN - ĐẠI HỌC QUỐC GIA HÀ NỘI)</h2>
      <p><strong>Địa chỉ:</strong> Tầng 3, Nhà B, Trường Đại học Khoa học Xã hội và Nhân văn, 336 Nguyễn Trãi, Thanh Xuân, Hà Nội</p>
      <div class="site-footer-contact">
        <p><strong>Điện thoại:</strong> <span></span></p>
        <p><strong>Email:</strong> <span></span></p>
      </div>
    </div>
  </div>
</footer>
<script>
if (typeof window.folToast !== 'function') {
    window.folToast = function (opts) {
        opts = opts || {};
        var type = opts.type || 'info';
        var colors = {
            success: { bg: '#ecfdf5', border: '#a7f3d0', text: '#065f46' },
            error: { bg: '#fef2f2', border: '#fecaca', text: '#991b1b' },
            warning: { bg: '#fffbeb', border: '#fde68a', text: '#92400e' },
            info: { bg: '#eff6ff', border: '#bfdbfe', text: '#1e40af' }
        };
        var c = colors[type] || colors.info;
        var wrap = document.getElementById('fol-global-toast-wrap');
        if (!wrap) {
            wrap = document.createElement('div');
            wrap.id = 'fol-global-toast-wrap';
            wrap.style.cssText = 'position:fixed;top:20px;right:20px;z-index:99999;display:flex;flex-direction:column;gap:10px;max-width:380px;width:calc(100% - 40px);pointer-events:none;';
            document.body.appendChild(wrap);
        }
        var el = document.createElement('div');
        el.style.cssText = 'pointer-events:auto;background:' + c.bg + ';border:1px solid ' + c.border + ';color:' + c.text + ';padding:14px 16px;border-radius:12px;box-shadow:0 10px 25px rgba(15,23,42,0.12);font-size:14px;line-height:1.5;font-weight:500;';
        el.textContent = opts.title ? (opts.title + ': ' + (opts.message || '')) : (opts.message || '');
        wrap.appendChild(el);
        setTimeout(function () { if (el.parentNode) el.parentNode.removeChild(el); }, opts.duration || 5000);
    };
}
</script>