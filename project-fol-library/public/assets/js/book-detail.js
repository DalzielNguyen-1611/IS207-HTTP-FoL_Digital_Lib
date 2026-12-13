// Hệ thống Thông báo Nổi (Floating Toast Notification) - Đồng bộ UI Thư viện Khoa Văn học
function folToast({ type = 'info', title = '', message = '', note = '', action = null, duration = 7000 }) {
  let container = document.querySelector('.fol-toast-container')
  if (!container) {
    container = document.createElement('div')
    container.className = 'fol-toast-container'
    container.setAttribute('aria-live', 'polite')
    container.setAttribute('aria-atomic', 'true')
    document.body.appendChild(container)
  }

  const toast = document.createElement('div')
  toast.className = `fol-toast toast-${type}`
  toast.setAttribute('role', type === 'error' ? 'alert' : 'status')

  let iconSvg = ''
  if (type === 'success') {
    iconSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>'
  } else if (type === 'error') {
    iconSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>'
  } else if (type === 'warning') {
    iconSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>'
  } else {
    iconSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>'
  }

  let actionHtml = ''
  if (action && action.href && action.text) {
    actionHtml = `<a href="${action.href}" class="fol-toast-action">${action.text} &rarr;</a>`
  }

  let noteHtml = ''
  if (note) {
    noteHtml = `<div class="fol-toast-note"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/></svg><span>${note}</span></div>`
  }

  toast.innerHTML = `
    <div class="fol-toast-icon-wrap">${iconSvg}</div>
    <div class="fol-toast-content">
      ${title ? `<div class="fol-toast-title">${title}</div>` : ''}
      <div class="fol-toast-message">${message}</div>
      ${noteHtml}
      ${actionHtml}
    </div>
    <button type="button" class="fol-toast-close" aria-label="Đóng thông báo">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
    </button>
    ${duration > 0 ? '<div class="fol-toast-progress"><div class="fol-toast-progress-bar"></div></div>' : ''}
  `

  container.appendChild(toast)

  const closeBtn = toast.querySelector('.fol-toast-close')
  const progressBar = toast.querySelector('.fol-toast-progress-bar')

  let isClosed = false
  function closeToast() {
    if (isClosed) return
    isClosed = true
    toast.classList.add('is-hiding')
    toast.addEventListener('animationend', () => {
      toast.remove()
      if (container.children.length === 0) container.remove()
    }, { once: true })
  }

  closeBtn?.addEventListener('click', closeToast)

  if (duration > 0 && progressBar) {
    let startTime = Date.now()
    let timerId = null
    let isPaused = false

    function animateProgress() {
      if (isPaused) return
      const elapsed = Date.now() - startTime
      const progress = Math.max(0, 1 - (elapsed / duration))
      progressBar.style.transform = `scaleX(${progress})`
      if (progress <= 0) {
        closeToast()
      } else {
        timerId = requestAnimationFrame(animateProgress)
      }
    }

    timerId = requestAnimationFrame(animateProgress)

    toast.addEventListener('mouseenter', () => {
      isPaused = true
      cancelAnimationFrame(timerId)
    })

    toast.addEventListener('mouseleave', () => {
      if (isClosed) return
      isPaused = false
      const currentScaleMatch = progressBar.style.transform.match(/scaleX\(([\d.]+)\)/)
      const currentScale = currentScaleMatch ? parseFloat(currentScaleMatch[1]) : 1
      startTime = Date.now() - ((1 - currentScale) * duration)
      timerId = requestAnimationFrame(animateProgress)
    })
  }

  return { close: closeToast }
}

// Gắn vào window để các tính năng khác có thể tái sử dụng
window.folToast = folToast

// Điều khiển tương tác trang chi tiết sách
const borrowButton = document.querySelector('#borrow-demo')
const favoriteButton = document.querySelector('#favorite-demo')
const feedback = document.querySelector('#detail-feedback')

// 1. Thao tác Đăng ký giữ tài liệu thực tế qua API Backend
borrowButton?.addEventListener('click', async () => {
  const isLoggedIn = borrowButton.dataset.loggedIn === '1'
  const bookId = borrowButton.dataset.bookId

  if (!isLoggedIn) {
    folToast({
      type: 'warning',
      title: 'Yêu cầu đăng nhập',
      message: 'Bạn cần đăng nhập tài khoản sinh viên để đăng ký giữ tài liệu.',
      action: {
        text: 'Chuyển đến trang Đăng nhập',
        href: '/login?redirect=' + encodeURIComponent(window.location.pathname + window.location.search),
      },
      duration: 8000,
    })
    return
  }

  if (!bookId) return

  borrowButton.disabled = true
  const originalText = borrowButton.textContent
  borrowButton.textContent = 'Đang xử lý phân bổ...'

  try {
    const res = await fetch('/api/books/reserve', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
      },
      body: JSON.stringify({ book_id: bookId }),
    })

    if (res.status === 401) {
      borrowButton.disabled = false
      borrowButton.textContent = originalText
      folToast({
        type: 'warning',
        title: 'Phiên làm việc đã hết hạn',
        message: 'Vui lòng đăng nhập lại tài khoản để tiếp tục giữ tài liệu.',
        action: {
          text: 'Đăng nhập ngay',
          href: '/login?redirect=' + encodeURIComponent(window.location.pathname + window.location.search),
        },
        duration: 8000,
      })
      return
    }

    let data
    try {
      data = await res.json()
    } catch (e) {
      throw new Error('Máy chủ phản hồi định dạng không hợp lệ.')
    }

    if (data.success) {
      borrowButton.textContent = '✓ Đã giữ sách thành công'
      borrowButton.style.backgroundColor = '#1e7e34'

      // Làm nổi bật mã cuốn sách nếu có trong chuỗi
      const formattedMessage = (data.message || '').replace(
        /\(Mã:\s*([^)]+)\)/i,
        '(Mã: <span class="fol-toast-badge">$1</span>)'
      )

      folToast({
        type: 'success',
        title: 'Giữ sách thành công!',
        message: formattedMessage,
        note: 'Vui lòng xuất trình thẻ sinh viên tại quầy thư viện để nhận sách.',
        action: {
          text: 'Xem trong Hồ sơ bạn đọc',
          href: '/profile#holds',
        },
        duration: 8500,
      })
    } else {
      borrowButton.disabled = false
      borrowButton.textContent = originalText
      const errorMsg = data.message || data.error || 'Không thể hoàn tất yêu cầu giữ sách.'
      folToast({
        type: 'error',
        title: 'Không thể giữ sách',
        message: errorMsg,
        duration: 7000,
      })
    }
  } catch (err) {
    borrowButton.disabled = false
    borrowButton.textContent = originalText
    const msg = err.message || 'Lỗi kết nối máy chủ khi gửi yêu cầu giữ sách.'
    console.error(err)
    folToast({
      type: 'error',
      title: 'Lỗi kết nối máy chủ',
      message: msg,
      duration: 7000,
    })
  }
})

// 2. Quản lý danh sách Yêu thích kết nối CSDL và LocalStorage
const favoriteStorageKey = 'fol-demo-favorites-v1'

function readFavorite() {
  const stored = JSON.parse(localStorage.getItem(favoriteStorageKey) ?? '[]')
  if (!Array.isArray(stored)) return []
  const unique = new Map()
  stored.forEach((item) => {
    const book = item && typeof item === 'object'
      ? { id: String(item.id ?? '').trim(), title: String(item.title ?? ''), author: String(item.author ?? ''), cover: String(item.cover ?? '') }
      : { id: String(item ?? '').trim(), title: '', author: '', cover: '' }
    if (book.id) unique.set(book.id, book)
  })
  return [...unique.values()]
}

function updateFavoriteButton(selected) {
  if (!favoriteButton) return
  favoriteButton.setAttribute('aria-pressed', String(selected))
  favoriteButton.textContent = selected ? 'Đã thêm vào yêu thích' : 'Thêm vào yêu thích'
}

if (favoriteButton) {
  const bookId = String(favoriteButton.dataset.bookId || '').trim()
  const currentBook = {
    id: bookId,
    title: favoriteButton.dataset.bookTitle || '',
    author: favoriteButton.dataset.bookAuthor || '',
    cover: favoriteButton.dataset.bookCover || '/assets/images/default-book-cover.jpg',
  }

  if (bookId !== '') {
    favoriteButton.addEventListener('click', async () => {
      const isLoggedIn = favoriteButton.dataset.loggedIn === '1'

      // Bắt buộc đăng nhập trước khi thêm vào danh sách yêu thích
      if (!isLoggedIn) {
        folToast({
          type: 'warning',
          title: 'Yêu cầu đăng nhập',
          message: 'Bạn cần đăng nhập tài khoản sinh viên để lưu tài liệu vào danh sách yêu thích.',
          action: {
            text: 'Chuyển đến trang Đăng nhập',
            href: '/login?redirect=' + encodeURIComponent(window.location.pathname + window.location.search),
          },
          duration: 8000,
        })
        return
      }

      favoriteButton.disabled = true

      try {
        const res = await fetch('/api/favorites/toggle', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
          },
          body: JSON.stringify({ book_id: bookId }),
        })

        if (res.status === 401) {
          favoriteButton.disabled = false
          folToast({
            type: 'warning',
            title: 'Phiên làm việc đã hết hạn',
            message: 'Vui lòng đăng nhập lại tài khoản để lưu tài liệu vào danh sách yêu thích.',
            action: {
              text: 'Đăng nhập ngay',
              href: '/login?redirect=' + encodeURIComponent(window.location.pathname + window.location.search),
            },
            duration: 8000,
          })
          return
        }

        let data
        try {
          data = await res.json()
        } catch (e) {
          throw new Error('Máy chủ phản hồi định dạng không hợp lệ.')
        }

        if (data.success) {
          const isFav = !!data.is_favorite
          updateFavoriteButton(isFav)

          // Đồng bộ với localStorage
          try {
            const favorites = readFavorite()
            const nextFavorites = isFav
              ? [...favorites.filter((book) => book.id !== bookId), currentBook]
              : favorites.filter((book) => book.id !== bookId)
            localStorage.setItem(favoriteStorageKey, JSON.stringify(nextFavorites))
          } catch {}

          folToast({
            type: isFav ? 'success' : 'info',
            title: isFav ? 'Đã lưu yêu thích' : 'Đã bỏ yêu thích',
            message: isFav
              ? 'Đã thêm tài liệu vào danh sách yêu thích. Bạn sẽ nhận thông báo khi có bản sách sẵn sàng.'
              : 'Đã xóa tài liệu khỏi danh sách yêu thích.',
            action: isFav ? { text: 'Xem danh sách yêu thích', href: '/profile#favorites' } : null,
            duration: 5000,
          })
        } else {
          folToast({
            type: 'error',
            title: 'Lỗi',
            message: data.message || 'Không thể cập nhật danh sách yêu thích.',
            duration: 5000,
          })
        }
      } catch (err) {
        folToast({
          type: 'error',
          title: 'Lỗi kết nối',
          message: 'Lỗi kết nối máy chủ khi cập nhật yêu thích.',
          duration: 5000,
        })
      } finally {
        favoriteButton.disabled = false
      }
    })
  }
}

// Xử lý bật/tắt hiển thị toàn bộ bản sách vật lý
const btnToggleCopies = document.getElementById('btnToggleAllCopies')
if (btnToggleCopies) {
  btnToggleCopies.addEventListener('click', function () {
    const extraRows = document.querySelectorAll('.copy-row-extra')
    const isExpanded = btnToggleCopies.getAttribute('aria-expanded') === 'true'
    const totalCount = 5 + extraRows.length

    if (isExpanded) {
      extraRows.forEach((row) => (row.style.display = 'none'))
      btnToggleCopies.setAttribute('aria-expanded', 'false')
      btnToggleCopies.textContent = `Xem tất cả (${totalCount} bản)`
    } else {
      extraRows.forEach((row) => (row.style.display = ''))
      btnToggleCopies.setAttribute('aria-expanded', 'true')
      btnToggleCopies.textContent = 'Thu gọn (hiển thị 5 bản)'
    }
  })
}

// Xử lý bật/tắt xem thêm giới thiệu sách nếu nội dung dài hơn 4 dòng
function initBookIntroToggle() {
  const introText = document.getElementById('bookIntroText')
  const btnIntroToggle = document.getElementById('btnIntroToggle')
  if (!introText || !btnIntroToggle) return

  const checkOverflow = () => {
    const isOverflowing = introText.scrollHeight > introText.clientHeight + 4
    if (isOverflowing) {
      btnIntroToggle.style.display = 'inline-flex'
    } else if (!introText.classList.contains('is-expanded')) {
      btnIntroToggle.style.display = 'none'
    }
  }

  checkOverflow()
  window.addEventListener('resize', checkOverflow)

  btnIntroToggle.addEventListener('click', function () {
    const isExpanded = introText.classList.contains('is-expanded')
    if (isExpanded) {
      introText.classList.remove('is-expanded')
      btnIntroToggle.setAttribute('aria-expanded', 'false')
      btnIntroToggle.innerHTML = 'Xem thêm &darr;'
    } else {
      introText.classList.add('is-expanded')
      btnIntroToggle.setAttribute('aria-expanded', 'true')
      btnIntroToggle.innerHTML = 'Thu gọn &uarr;'
    }
  })
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initBookIntroToggle)
} else {
  initBookIntroToggle()
}


