// Giao diện Quầy mượn trả Thư viện Khoa Văn học kết nối API CSDL thời gian thực
document.addEventListener('DOMContentLoaded', () => {
  const counterForm = document.querySelector('#counter-form')
  const studentInput = document.querySelector('#counter-student')
  const bookSelect = document.querySelector('#counter-book')
  const dueInput = document.querySelector('#counter-due')
  const counterFeedback = document.querySelector('#counter-feedback')
  const counterRows = document.querySelector('#counter-loans')
  const counterEmpty = document.querySelector('#counter-empty')

  const holdsBody = document.querySelector('#counter-holds-body')
  const holdsBadge = document.querySelector('#holds-badge')
  const quickLecturerBtn = document.querySelector('#btn-quick-lecturer')

  // Return dialog
  const returnDialog = document.querySelector('#return-dialog')
  const returnForm = document.querySelector('#return-form')
  const returnTitle = document.querySelector('#return-title')
  const returnDescription = document.querySelector('#return-description')
  const returnDetailId = document.querySelector('#return-detail-id')
  const returnCondition = document.querySelector('#return-condition')
  const returnReasonField = document.querySelector('#return-reason-field')
  const returnReason = document.querySelector('#return-reason')
  const returnFee = document.querySelector('#return-fee')
  const cancelReturn = document.querySelector('#cancel-return')
  const copyInput = document.querySelector('#counter-copy')
  if (bookSelect && copyInput) {
    const syncCopyOptions = () => {
      const bookId = bookSelect.value
      const copies = (window.COUNTER_AVAILABLE_COPIES && window.COUNTER_AVAILABLE_COPIES[bookId]) || []
      copyInput.replaceChildren()
      const defaultOpt = document.createElement('option')
      defaultOpt.value = ''
      defaultOpt.textContent = copies.length > 0 ? 'Chọn mã cuốn' : (bookId ? 'Không có cuốn sẵn sàng' : 'Chọn mã cuốn')
      copyInput.append(defaultOpt)
      copies.forEach((copyId) => {
        const opt = document.createElement('option')
        opt.value = copyId
        opt.textContent = copyId
        copyInput.append(opt)
      })
      copyInput.disabled = copies.length === 0
    }
    bookSelect.addEventListener('change', syncCopyOptions)
    syncCopyOptions()
  }

  const returnCode = document.querySelector('#return-code')
  const borrowerProfile = document.querySelector('#borrower-profile')
  const returnResults = document.querySelector('#return-results')
  let lookupRequest
  let selectedCode = ''

  function clearBorrower() {
    lookupRequest?.abort()
    selectedCode = ''
    borrowerProfile.hidden = true
    returnResults.hidden = true
    counterRows.replaceChildren()
    counterEmpty.textContent = ''
  }

  async function lookupBorrower(code) {
    clearBorrower()
    if (!code) return
    lookupRequest = new AbortController()
    const { signal } = lookupRequest
    counterEmpty.textContent = 'Đang tra cứu…'
    try {
      const response = await fetch('/api/librarian/counter/data?borrower=' + encodeURIComponent(code), {
        signal, cache: 'no-store'
      })
      const data = await response.json()
      if (signal.aborted) return
      if (!response.ok || !data.success) throw new Error()
      if (!data.borrower) {
        counterEmpty.textContent = 'Không tìm thấy bạn đọc. Vui lòng kiểm tra lại mã.'
        return
      }
      selectedCode = code
      document.querySelector('#borrower-name').textContent = data.borrower.name
      document.querySelector('#borrower-info').textContent = [data.borrower.code, data.borrower.email].filter(Boolean).join(' · ')
      borrowerProfile.hidden = false
      counterEmpty.textContent = data.loans.length ? `Đang mượn ${data.loans.length} cuốn` : 'Bạn đọc hiện không mượn sách.'
      renderLoansTable(data.loans)
      returnResults.hidden = !data.loans.length
    } catch (error) {
      if (!signal.aborted) counterEmpty.textContent = 'Không thể tra cứu. Vui lòng thử lại.'
    }
  }

  returnCode.addEventListener('input', clearBorrower)
  document.querySelector('#return-search').addEventListener('submit', event => {
    event.preventDefault()
    lookupBorrower(returnCode.value.trim())
  })
  let currentHolds = []

  // 1. Tải dữ liệu quầy từ máy chủ
  async function loadCounterData() {
    try {
      if (selectedCode) await lookupBorrower(selectedCode)
      const res = await fetch('/api/librarian/counter/data?holds_only=1')
      const data = await res.json()
      if (data.success) {
        currentHolds = data.holds || []
        renderHoldsTable()
      } else if (holdsBody) {
        holdsBody.innerHTML = `<tr><td colspan="6" style="text-align:center;color:#dc2626;padding:18px;">${data.message || 'Không thể tải danh sách giữ sách.'}</td></tr>`
      }
    } catch (err) {
      console.error('Lỗi nạp dữ liệu quầy:', err)
      if (holdsBody) {
        holdsBody.innerHTML = '<tr><td colspan="6" style="text-align:center;color:#dc2626;padding:18px;">Lỗi kết nối máy chủ khi tải danh sách giữ sách.</td></tr>'
      }
    }
  }

  const renewalBody = document.querySelector('#renewal-body')
  const renewalStatus = document.querySelector('#renewal-status')
  const renewalDialog = document.querySelector('#renewal-dialog')
  const renewalReason = document.querySelector('#renewal-reason')
  const renewalConfirm = document.querySelector('#renewal-confirm')
  const renewalError = document.querySelector('#renewal-error')
  const renewalRefresh = document.querySelector('#renewal-refresh')
  const pageSize = 5
  let renewals = []
  let page = 1
  let renewalRequest = 0

  async function loadRenewals() {
    const request = ++renewalRequest
    renewalRefresh.disabled = true
    try {
      const response = await fetch('/api/librarian/counter/data?renewals=1', { cache: 'no-store' })
      const data = await response.json()
      if (request !== renewalRequest) return
      if (!response.ok || !Array.isArray(data.renewals)) throw new Error()
      renewals = data.renewals
      renderRenewals()
    } catch {
      if (request !== renewalRequest) return
      document.querySelector('#renewal-results').hidden = true
      document.querySelector('#renewal-count').textContent = ''
      renewalStatus.textContent = 'Không tải được yêu cầu gia hạn. Vui lòng làm mới.'
    } finally {
      if (request === renewalRequest) renewalRefresh.disabled = false
    }
  }

  function renderRenewals() {
    const pages = Math.ceil(renewals.length / pageSize)
    page = Math.max(1, Math.min(page, pages))
    document.querySelector('#renewal-count').textContent = `${renewals.length} yêu cầu`
    document.querySelector('#renewal-results').hidden = !pages
    renewalStatus.textContent = pages ? '' : 'Không có yêu cầu gia hạn chờ duyệt.'
    document.querySelector('#renewal-pages').hidden = pages <= 1
    document.querySelector('#renewal-page').textContent = `Trang ${page} / ${pages}`
    document.querySelector('#renewal-prev').disabled = page === 1
    document.querySelector('#renewal-next').disabled = page >= pages
    renewalBody.replaceChildren()
    for (const item of renewals.slice((page - 1) * pageSize, page * pageSize)) {
      const row = renewalBody.insertRow()
      row.innerHTML = `
        <td data-label="MSSV">${escapeHtml(item.student_code || '—')}</td>
        <td data-label="Họ tên">${escapeHtml(item.student_name || '—')}</td>
        <td data-label="Tên sách"><strong>${escapeHtml(item.book_title)}<small>${escapeHtml(item.book_copy)}</small></strong></td>
        <td data-label="Hạn trả">${escapeHtml(formatDate(item.due_date))}</td>
        <td data-label="Xin thêm">${Number(item.days)} ngày</td>
        <td><div class="renewal-buttons">
          <button type="button" class="staff-action-button" data-action="approve">Duyệt</button>
          <button type="button" class="staff-action-button" data-action="reject">Từ chối</button>
        </div></td>`
      row.addEventListener('click', (event) => {
        const button = event.target.closest('[data-action]')
        if (button) reviewRenewal(item, button.dataset.action)
      })
    }
  }

  renewalRefresh.addEventListener('click', loadRenewals)
  document.querySelector('#renewal-prev').addEventListener('click', () => { page--; renderRenewals() })
  document.querySelector('#renewal-next').addEventListener('click', () => { page++; renderRenewals() })
  document.querySelector('#renewal-cancel').addEventListener('click', () => renewalDialog.close())
  renewalDialog.addEventListener('cancel', event => {
    if (renewalConfirm.disabled) event.preventDefault()
  })

  function reviewRenewal(item, action) {
    const reject = action === 'reject'
    renewalDialog.dataset.id = item.id
    renewalDialog.dataset.action = action
    document.querySelector('#renewal-title').textContent = reject ? 'Từ chối gia hạn' : 'Duyệt gia hạn'
    const deadline = reject ? 'Giữ hạn trả hiện tại' : 'Hạn trả mới'
    document.querySelector('#renewal-summary').textContent =
      `${item.student_name || item.student_code} · ${item.book_title} (${item.book_copy}). ${deadline}: ${formatDate(reject ? item.due_date : item.proposed_date)}.`
    document.querySelector('#renewal-note').textContent = item.note ? `Ghi chú của bạn đọc: ${item.note}` : ''
    document.querySelector('#renewal-reason-field').hidden = !reject
    renewalReason.required = reject
    renewalReason.value = ''
    renewalError.textContent = ''
    renewalConfirm.textContent = reject ? 'Xác nhận từ chối' : 'Xác nhận duyệt'
    renewalDialog.showModal()
    if (reject) renewalReason.focus()
  }

  document.querySelector('#renewal-form').addEventListener('submit', async event => {
    event.preventDefault()
    if (renewalConfirm.disabled) return
    const { id, action } = renewalDialog.dataset
    const payload = { renewal_id: Number(id) }
    if (action === 'reject') {
      payload.reason = renewalReason.value.trim()
      if (!payload.reason) {
        renewalError.textContent = 'Vui lòng nhập lý do từ chối.'
        return
      }
    }
    const cancel = document.querySelector('#renewal-cancel')
    renewalConfirm.disabled = cancel.disabled = true
    renewalError.textContent = ''
    try {
      const response = await fetch('/api/librarian/counter/renew-' + action, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
        body: JSON.stringify(payload),
      })
      const result = await response.json()
      if (!response.ok || !result.success) {
        renewalError.textContent = result.message || 'Không thể xử lý yêu cầu.'
        return
      }
      renewalDialog.close()
      folToast({ type: 'success', message: result.message })
      await loadRenewals()
      if (selectedCode) await lookupBorrower(selectedCode)
    } catch {
      renewalError.textContent = 'Chưa xác nhận được kết quả. Hãy làm mới danh sách trước khi thử lại.'
    } finally {
      renewalConfirm.disabled = cancel.disabled = false
    }
  })

  loadRenewals()

  // 2. Hiển thị bảng Yêu cầu giữ sách chờ nhận
  function renderHoldsTable() {
    if (!holdsBody) return
    holdsBody.replaceChildren()

    if (holdsBadge) {
      holdsBadge.textContent = `${currentHolds.length} yêu cầu`
    }

    if (currentHolds.length === 0) {
      const tr = document.createElement('tr')
      tr.innerHTML = '<td colspan="6" style="text-align:center;color:#64748b;padding:16px;">Hiện không có yêu cầu giữ sách nào đang chờ nhận.</td>'
      holdsBody.append(tr)
      return
    }

    currentHolds.forEach((hold) => {
      const tr = document.createElement('tr')
      const remainingText = hold.remaining_hours > 0 ? `(Còn ~${hold.remaining_hours} giờ)` : '<span style="color:#dc2626;">(Sắp hết hạn)</span>'

      tr.innerHTML = `
        <th scope="row"><strong>${escapeHtml(hold.student_code)}</strong></th>
        <td>${escapeHtml(hold.student_name)}</td>
        <td><strong>${escapeHtml(hold.book_title)}</strong></td>
        <td><span class="meta-code">${escapeHtml(hold.book_copy)}</span></td>
        <td>
          ${formatDateTime(hold.thoi_gian_het_han)}
          <div style="font-size:11px;color:#b45309;">${remainingText}</div>
        </td>
        <td style="text-align:center;">
          <button type="button" class="btn-create-hold-loan staff-action-button" data-hold-id="${hold.reservation_id}" style="background:#24445c;color:#fff;border-color:#24445c;padding:5px 12px;font-size:12px;font-weight:600;cursor:pointer;">
            Lập phiếu nhận sách
          </button>
        </td>
      `
      holdsBody.append(tr)
    })
  }

  // 3. Hiển thị bảng Phiếu mượn đang xử lý
  function renderLoansTable(currentLoans) {
    counterRows.replaceChildren()

    currentLoans.forEach((loan) => {
      const tr = document.createElement('tr')
      const isOverdue = loan.overdue_days > 0
      const statusClass = isOverdue ? 'is-overdue' : (loan.trang_thai === 'DangMuon' ? 'is-available' : '')
      const statusText = isOverdue ? `Quá hạn ${loan.overdue_days} ngày` : (loan.trang_thai === 'DangMuon' ? 'Đang mượn' : loan.trang_thai)

      tr.innerHTML = `
        <th scope="row">
          ${escapeHtml(loan.book_title)}
          <div class="loan-identifiers">
            <span>Cuốn ${escapeHtml(loan.book_copy)}</span>
            <span>Phiếu ${escapeHtml(loan.ma_phieu)}</span>
          </div>
        </th>
        <td class="loan-deadline">
          <span><span class="mobile-due-label">Hạn trả </span>${formatDate(loan.han_tra)}</span>
          <span class="loan-status ${statusClass}">${statusText}</span>
        </td>
        <td>
          <div class="return-actions">
            <button type="button" class="btn-return-book staff-action-button" data-detail-id="${loan.detail_id}" data-title="${escapeHtml(loan.book_title)}" data-copy="${escapeHtml(loan.book_copy)}" data-student="${escapeHtml(loan.student_code)}" data-overdue="${loan.overdue_days}" style="cursor:pointer;">
              Trả sách
            </button>
            <button type="button" class="btn-recall-book staff-action-button" data-detail-id="${loan.detail_id}" data-title="${escapeHtml(loan.book_title)}" title="Thu hồi sách ưu tiên cho Giảng viên">
              Thu hồi (GV)
            </button>
          </div>
        </td>
      `
      counterRows.append(tr)
    })
  }

  // 4. Lập phiếu mượn từ Giữ sách
  document.addEventListener('click', async (e) => {
    const btn = e.target.closest('.btn-create-hold-loan')
    if (!btn) return

    const holdId = parseInt(btn.dataset.holdId, 10)
    if (!holdId) return

    btn.disabled = true
    btn.textContent = 'Đang lập...'

    try {
      const res = await fetch('/api/librarian/counter/create-from-hold', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '' },
        body: JSON.stringify({ reservation_id: holdId }),
      })
      const data = await res.json()
      if (data.success) {
        folToast({ type: (String(data.message).toLowerCase().includes("thành công") || String(data.message).toLowerCase().includes("hoàn tất") || String(data.message).toLowerCase().includes("đã lưu") || String(data.message).toLowerCase().includes("đã thêm") || String(data.message).toLowerCase().includes("đã xóa") || String(data.message).toLowerCase().includes("đã cập nhật")) ? "success" : "error", message: data.message })
        await loadCounterData()
      } else {
        folToast({ type: (String('Lỗi: ' + data.message).toLowerCase().includes("thành công") || String('Lỗi: ' + data.message).toLowerCase().includes("hoàn tất") || String('Lỗi: ' + data.message).toLowerCase().includes("đã lưu") || String('Lỗi: ' + data.message).toLowerCase().includes("đã thêm") || String('Lỗi: ' + data.message).toLowerCase().includes("đã xóa") || String('Lỗi: ' + data.message).toLowerCase().includes("đã cập nhật")) ? "success" : "error", message: 'Lỗi: ' + data.message })
        btn.disabled = false
        btn.textContent = 'Lập phiếu nhận sách'
      }
    } catch (err) {
      folToast({ type: (String('Lỗi kết nối khi lập phiếu mượn từ giữ sách.').toLowerCase().includes("thành công") || String('Lỗi kết nối khi lập phiếu mượn từ giữ sách.').toLowerCase().includes("hoàn tất") || String('Lỗi kết nối khi lập phiếu mượn từ giữ sách.').toLowerCase().includes("đã lưu") || String('Lỗi kết nối khi lập phiếu mượn từ giữ sách.').toLowerCase().includes("đã thêm") || String('Lỗi kết nối khi lập phiếu mượn từ giữ sách.').toLowerCase().includes("đã xóa") || String('Lỗi kết nối khi lập phiếu mượn từ giữ sách.').toLowerCase().includes("đã cập nhật")) ? "success" : "error", message: 'Lỗi kết nối khi lập phiếu mượn từ giữ sách.' })
      btn.disabled = false
      btn.textContent = 'Lập phiếu nhận sách'
    }
  })

  // 5. Mượn trực tiếp tại quầy
  counterForm?.addEventListener('submit', async (e) => {
    e.preventDefault()
    const studentCode = studentInput?.value?.trim()
    const bookId = bookSelect?.value?.trim()
    const dueDate = dueInput?.value?.trim()

    if (!studentCode || !bookId) {
      folToast({ type: (String('Vui lòng nhập mã sinh viên và chọn sách cần mượn.').toLowerCase().includes("thành công") || String('Vui lòng nhập mã sinh viên và chọn sách cần mượn.').toLowerCase().includes("hoàn tất") || String('Vui lòng nhập mã sinh viên và chọn sách cần mượn.').toLowerCase().includes("đã lưu") || String('Vui lòng nhập mã sinh viên và chọn sách cần mượn.').toLowerCase().includes("đã thêm") || String('Vui lòng nhập mã sinh viên và chọn sách cần mượn.').toLowerCase().includes("đã xóa") || String('Vui lòng nhập mã sinh viên và chọn sách cần mượn.').toLowerCase().includes("đã cập nhật")) ? "success" : "error", message: 'Vui lòng nhập mã sinh viên và chọn sách cần mượn.' })
      return
    }

    const submitBtn = counterForm.querySelector('button[type="submit"]')
    if (submitBtn) {
      submitBtn.disabled = true
      submitBtn.textContent = 'Đang tạo...'
    }

    try {
      const res = await fetch('/api/librarian/counter/create-loan', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '' },
        body: JSON.stringify({
          student_code: studentCode,
          copy_id: (copyInput && copyInput.value) ? copyInput.value : bookId,
          manual_due_date: dueDate || null,
        }),
      })
      const data = await res.json()
      if (data.success) {
        folToast({ type: (String(data.message).toLowerCase().includes("thành công") || String(data.message).toLowerCase().includes("hoàn tất") || String(data.message).toLowerCase().includes("đã lưu") || String(data.message).toLowerCase().includes("đã thêm") || String(data.message).toLowerCase().includes("đã xóa") || String(data.message).toLowerCase().includes("đã cập nhật")) ? "success" : "error", message: data.message })
        counterForm.reset()
        await loadCounterData()
      } else {
        folToast({ type: (String('Lỗi: ' + data.message).toLowerCase().includes("thành công") || String('Lỗi: ' + data.message).toLowerCase().includes("hoàn tất") || String('Lỗi: ' + data.message).toLowerCase().includes("đã lưu") || String('Lỗi: ' + data.message).toLowerCase().includes("đã thêm") || String('Lỗi: ' + data.message).toLowerCase().includes("đã xóa") || String('Lỗi: ' + data.message).toLowerCase().includes("đã cập nhật")) ? "success" : "error", message: 'Lỗi: ' + data.message })
      }
    } catch (err) {
      folToast({ type: (String('Lỗi kết nối khi lập phiếu mượn trực tiếp.').toLowerCase().includes("thành công") || String('Lỗi kết nối khi lập phiếu mượn trực tiếp.').toLowerCase().includes("hoàn tất") || String('Lỗi kết nối khi lập phiếu mượn trực tiếp.').toLowerCase().includes("đã lưu") || String('Lỗi kết nối khi lập phiếu mượn trực tiếp.').toLowerCase().includes("đã thêm") || String('Lỗi kết nối khi lập phiếu mượn trực tiếp.').toLowerCase().includes("đã xóa") || String('Lỗi kết nối khi lập phiếu mượn trực tiếp.').toLowerCase().includes("đã cập nhật")) ? "success" : "error", message: 'Lỗi kết nối khi lập phiếu mượn trực tiếp.' })
    } finally {
      if (submitBtn) {
        submitBtn.disabled = false
        submitBtn.textContent = 'Tạo phiếu'
      }
    }
  })

  // 6. Xử lý mở hộp thoại Trả sách
  document.addEventListener('click', (e) => {
    const btn = e.target.closest('.btn-return-book')
    if (!btn) return

    const detailId = btn.dataset.detailId
    const title = btn.dataset.title
    const copy = btn.dataset.copy
    const student = btn.dataset.student
    const overdueDays = parseInt(btn.dataset.overdue || '0', 10)

    if (returnDetailId) returnDetailId.value = detailId
    if (returnDescription) {
      returnDescription.textContent = `${title} (Mã cuốn: ${copy}) · Bạn đọc: ${student}`
    }

    if (returnCondition) returnCondition.value = 'SanSang'
    if (returnReasonField) returnReasonField.hidden = true
    if (returnReason) {
      returnReason.value = ''
      returnReason.required = false
    }

    if (returnFee) {
      if (overdueDays > 0) {
        const fine = overdueDays * Number(returnFee.dataset.dailyFine)
        returnFee.innerHTML = `<span style="color:#b91c1c;font-weight:600;">Quá hạn ${overdueDays} ngày · Tiền phạt: ${fine.toLocaleString('vi-VN')} VNĐ</span>`
      } else {
        returnFee.textContent = 'Trả đúng hạn · Không có phí quá hạn.'
      }
    }

    returnDialog?.showModal()
  })

  returnCondition?.addEventListener('change', () => {
    const isSpecial = returnCondition.value === 'Hong' || returnCondition.value === 'Mat'
    if (returnReasonField) {
      returnReasonField.hidden = !isSpecial
    }
    if (returnReason) {
      returnReason.required = isSpecial
    }
  })

  cancelReturn?.addEventListener('click', () => {
    returnDialog?.close()
  })

  // 7. Xác nhận Trả sách
  returnForm?.addEventListener('submit', async (e) => {
    e.preventDefault()
    const detailId = parseInt(returnDetailId?.value || '0', 10)
    const condition = returnCondition?.value || 'SanSang'
    const reason = returnReason?.value?.trim() || null

    if (detailId <= 0) return

    const submitBtn = returnForm.querySelector('button[type="submit"]')
    if (submitBtn) {
      submitBtn.disabled = true
      submitBtn.textContent = 'Đang xử lý...'
    }

    try {
      const res = await fetch('/api/librarian/counter/return-book', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '' },
        body: JSON.stringify({ detail_id: detailId, condition, reason }),
      })
      const data = await res.json()
      if (data.success) {
        folToast({ type: (String(data.message).toLowerCase().includes("thành công") || String(data.message).toLowerCase().includes("hoàn tất") || String(data.message).toLowerCase().includes("đã lưu") || String(data.message).toLowerCase().includes("đã thêm") || String(data.message).toLowerCase().includes("đã xóa") || String(data.message).toLowerCase().includes("đã cập nhật")) ? "success" : "error", message: data.message })
        returnDialog?.close()
        await Promise.all([loadCounterData(), loadRenewals()])
      } else {
        folToast({ type: (String('Lỗi: ' + data.message).toLowerCase().includes("thành công") || String('Lỗi: ' + data.message).toLowerCase().includes("hoàn tất") || String('Lỗi: ' + data.message).toLowerCase().includes("đã lưu") || String('Lỗi: ' + data.message).toLowerCase().includes("đã thêm") || String('Lỗi: ' + data.message).toLowerCase().includes("đã xóa") || String('Lỗi: ' + data.message).toLowerCase().includes("đã cập nhật")) ? "success" : "error", message: 'Lỗi: ' + data.message })
      }
    } catch (err) {
      folToast({ type: (String('Lỗi kết nối khi xử lý trả sách.').toLowerCase().includes("thành công") || String('Lỗi kết nối khi xử lý trả sách.').toLowerCase().includes("hoàn tất") || String('Lỗi kết nối khi xử lý trả sách.').toLowerCase().includes("đã lưu") || String('Lỗi kết nối khi xử lý trả sách.').toLowerCase().includes("đã thêm") || String('Lỗi kết nối khi xử lý trả sách.').toLowerCase().includes("đã xóa") || String('Lỗi kết nối khi xử lý trả sách.').toLowerCase().includes("đã cập nhật")) ? "success" : "error", message: 'Lỗi kết nối khi xử lý trả sách.' })
    } finally {
      if (submitBtn) {
        submitBtn.disabled = false
        submitBtn.textContent = 'Xác nhận hoàn tất'
      }
    }
  })

  // 8. Thu hồi sách ưu tiên cho Giảng viên
  document.addEventListener('click', async (e) => {
    const btn = e.target.closest('.btn-recall-book')
    if (!btn) return

    const detailId = parseInt(btn.dataset.detailId, 10)
    const title = btn.dataset.title

    const reason = prompt(`Nhập lý do thu hồi cuốn '${title}' để phục vụ ưu tiên cho Giảng viên (lý do này sẽ được gửi email tới sinh viên):`)
    if (reason === null) return
    if (!reason.trim()) {
      folToast({ type: (String('Bắt buộc phải nhập lý do khi thu hồi tài liệu.').toLowerCase().includes("thành công") || String('Bắt buộc phải nhập lý do khi thu hồi tài liệu.').toLowerCase().includes("hoàn tất") || String('Bắt buộc phải nhập lý do khi thu hồi tài liệu.').toLowerCase().includes("đã lưu") || String('Bắt buộc phải nhập lý do khi thu hồi tài liệu.').toLowerCase().includes("đã thêm") || String('Bắt buộc phải nhập lý do khi thu hồi tài liệu.').toLowerCase().includes("đã xóa") || String('Bắt buộc phải nhập lý do khi thu hồi tài liệu.').toLowerCase().includes("đã cập nhật")) ? "success" : "error", message: 'Bắt buộc phải nhập lý do khi thu hồi tài liệu.' })
      return
    }

    btn.disabled = true
    try {
      const res = await fetch('/api/librarian/counter/recall-loan', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '' },
        body: JSON.stringify({ detail_id: detailId, reason: reason.trim() }),
      })
      const data = await res.json()
      if (data.success) {
        folToast({ type: (String(data.message).toLowerCase().includes("thành công") || String(data.message).toLowerCase().includes("hoàn tất") || String(data.message).toLowerCase().includes("đã lưu") || String(data.message).toLowerCase().includes("đã thêm") || String(data.message).toLowerCase().includes("đã xóa") || String(data.message).toLowerCase().includes("đã cập nhật")) ? "success" : "error", message: data.message })
        await loadCounterData()
      } else {
        folToast({ type: (String('Lỗi: ' + data.message).toLowerCase().includes("thành công") || String('Lỗi: ' + data.message).toLowerCase().includes("hoàn tất") || String('Lỗi: ' + data.message).toLowerCase().includes("đã lưu") || String('Lỗi: ' + data.message).toLowerCase().includes("đã thêm") || String('Lỗi: ' + data.message).toLowerCase().includes("đã xóa") || String('Lỗi: ' + data.message).toLowerCase().includes("đã cập nhật")) ? "success" : "error", message: 'Lỗi: ' + data.message })
        btn.disabled = false
      }
    } catch (err) {
      folToast({ type: (String('Lỗi kết nối khi thu hồi sách.').toLowerCase().includes("thành công") || String('Lỗi kết nối khi thu hồi sách.').toLowerCase().includes("hoàn tất") || String('Lỗi kết nối khi thu hồi sách.').toLowerCase().includes("đã lưu") || String('Lỗi kết nối khi thu hồi sách.').toLowerCase().includes("đã thêm") || String('Lỗi kết nối khi thu hồi sách.').toLowerCase().includes("đã xóa") || String('Lỗi kết nối khi thu hồi sách.').toLowerCase().includes("đã cập nhật")) ? "success" : "error", message: 'Lỗi kết nối khi thu hồi sách.' })
      btn.disabled = false
    }
  })

  // 9. Thêm nhanh hồ sơ Giảng viên
  quickLecturerBtn?.addEventListener('click', async () => {
    const fullName = prompt('Nhập họ và tên Giảng viên:')
    if (!fullName || !fullName.trim()) return

    const phone = prompt('Nhập số điện thoại (tùy chọn, có thể bỏ trống):')
    const email = prompt('Nhập email (tùy chọn, để trống sẽ tự tạo):')

    try {
      const res = await fetch('/api/librarian/counter/create-lecturer', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '' },
        body: JSON.stringify({ full_name: fullName.trim(), phone: phone?.trim() || null, email: email?.trim() || null }),
      })
      const data = await res.json()
      if (data.success) {
        folToast({ type: (String(data.message).toLowerCase().includes("thành công") || String(data.message).toLowerCase().includes("hoàn tất") || String(data.message).toLowerCase().includes("đã lưu") || String(data.message).toLowerCase().includes("đã thêm") || String(data.message).toLowerCase().includes("đã xóa") || String(data.message).toLowerCase().includes("đã cập nhật")) ? "success" : "error", message: data.message })
        if (studentInput) {
          studentInput.value = data.data.name
        }
      } else {
        folToast({ type: (String('Lỗi: ' + data.message).toLowerCase().includes("thành công") || String('Lỗi: ' + data.message).toLowerCase().includes("hoàn tất") || String('Lỗi: ' + data.message).toLowerCase().includes("đã lưu") || String('Lỗi: ' + data.message).toLowerCase().includes("đã thêm") || String('Lỗi: ' + data.message).toLowerCase().includes("đã xóa") || String('Lỗi: ' + data.message).toLowerCase().includes("đã cập nhật")) ? "success" : "error", message: 'Lỗi: ' + data.message })
      }
    } catch (err) {
      folToast({ type: (String('Lỗi kết nối khi tạo hồ sơ giảng viên.').toLowerCase().includes("thành công") || String('Lỗi kết nối khi tạo hồ sơ giảng viên.').toLowerCase().includes("hoàn tất") || String('Lỗi kết nối khi tạo hồ sơ giảng viên.').toLowerCase().includes("đã lưu") || String('Lỗi kết nối khi tạo hồ sơ giảng viên.').toLowerCase().includes("đã thêm") || String('Lỗi kết nối khi tạo hồ sơ giảng viên.').toLowerCase().includes("đã xóa") || String('Lỗi kết nối khi tạo hồ sơ giảng viên.').toLowerCase().includes("đã cập nhật")) ? "success" : "error", message: 'Lỗi kết nối khi tạo hồ sơ giảng viên.' })
    }
  })

  // Helper định dạng
  function escapeHtml(str) {
    if (!str) return ''
    return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;')
  }

  function formatDate(isoStr) {
    if (!isoStr) return '—'
    const parts = isoStr.split('-')
    if (parts.length === 3) return `${parts[2]}/${parts[1]}/${parts[0]}`
    return isoStr
  }

  function formatDateTime(isoStr) {
    if (!isoStr) return '—'
    const d = new Date(isoStr)
    if (isNaN(d.getTime())) return isoStr
    return `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')} ${String(d.getDate()).padStart(2, '0')}/${String(d.getMonth() + 1).padStart(2, '0')}/${d.getFullYear()}`
  }

  // Khởi động nạp dữ liệu ban đầu
  loadCounterData()
})
