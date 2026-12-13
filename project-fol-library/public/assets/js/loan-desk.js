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
        await loadCounterData()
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
