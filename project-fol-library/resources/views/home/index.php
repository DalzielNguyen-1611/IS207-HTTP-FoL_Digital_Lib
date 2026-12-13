<?php

declare(strict_types=1);

//Dữ liệu mẫu trang chủ
$libraryName = 'Thư viện Khoa Văn học';

// Hiển thị tối đa 8 đầu sách được tìm kiếm nhiều nhất.
$featureBooks = [];
try {
    $featuredData = (new \App\Services\BookService())->getPaginatedBooks(
        page: 1,
        perPage: 8,
        sort: 'popular'
    );

    foreach ($featuredData['items'] as $book) {
        $featureBooks[] = [
            'title' => $book['title'],
            'author' => $book['author'],
            'category' => $book['major'],
            'available' => (int)$book['availableQuantity'],
            'cover' => $book['cover_url'],
        ];
    }
} catch (\Throwable $exception) {
    error_log('Unable to load featured books: ' . $exception->getMessage());
}

?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <!-- Metadata $ CSS -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title><?= htmlspecialchars($libraryName, ENT_QUOTES, 'UTF-8') ?></title>

    <!-- Favicon biểu trưng Khoa Văn học -->
    <link rel="icon" type="image/png" href="/assets/images/logo70.png">
    <link rel="shortcut icon" type="image/x-icon" href="/favicon.ico">
    <link rel="apple-touch-icon" href="/assets/images/logo70.png">

    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/home.css">
    <link rel="stylesheet" href="/assets/css/70years.css">
    <link rel="stylesheet" href="/assets/css/footer.css">
</head>
<body>
    <?php
    $headerCurrentPath = '/';
    require __DIR__ . '/../partials/header.php';
    ?>

    <!-- Banner chính & tìm kiếm mẫu -->
    <main class="page" id="home">
        <section class="hero">
            <div class="hero-content">
                <!-- Nhãn kỷ niệm khoa Văn -->
                <div class="faculty-brand">
                    <img 
                        src="/assets/images/overview.png"
                        alt="Khoa Văn học - Trường Đại học Khoa học Xã hội và Nhân văn, VNH Hanoi. Hàn lâm - Liên ngành - Hội nhập."
                    >
                </div>





 


                <div class="home-search">
                    <form class="search-box" id="search" method="get" action="/books">
                        <input
                            type="search"
                            name="q"
                            aria-label="Tìm tên sách, tác giả hoặc từ khóa"
                            placeholder="Tìm tên sách, tác giả, từ khóa..."
                        >
                        <button type="submit">Tìm kiếm</button>
                    </form>

                </div>

                <div class="hero-headline">
                <h1>
                    Mỗi trang sách,<br>
                    một <span>chân trời mới</span>
                </h1>
            </div>


            </div>

            <!-- Minh họa kệ sách bằng CSS -->
            <div class="hero-art" aria-hidden="true">
                <div class="arch">
<?php for ($shelf = 0; $shelf < 3; $shelf++): ?>
                        <div class="shelf">
                            <?php for ($book = 0; $book < 6; $book++): ?>
                                <span class="book-spine"></span>
                            <?php endfor; ?> 
                        </div>
                    <?php endfor; ?>
                </div>

 
            </div> 
            



        </section>

        <!-- Danh sách sách nổi bật -->
         <section class="featured" aria-labelledby="featured-title">
            <!-- Tiêu đề danh sách -->
            <div class="featured-heading">
                <div>
                    <span class="eyebrow">ĐƯỢC CHỌN CHO BẠN</span>
                    <h2 id="featured-title">Sách nổi bật</h2>
                </div>

            </div>

            <?php if ($featureBooks === []): ?>
                <!-- Trạng thái danh sách rỗng -->
                <p class="books-empty">
                    Chưa có sách nổi bật. Bạn hãy quay lại sau nhé.
                </p>
            <?php else: ?>
                <!-- Trạng thái tìm kiếm trong danh sách mẫu -->
                <p id="search-summary" role="status" hidden></p>

                <!-- Thông báo khi không có sách phù hợp -->
                <p id="search-empty" class="books-empty" hidden>
                    Không tìm thấy danh sách phù hợp. Bạn hãy thử từ khóa khác.
                </p>

                <!-- Các thẻ sách từ dữ liệu mẫu -->
                <div class="books-grid">
                    <?php foreach ($featureBooks as $book): ?>
                        <article 
                            class="book-card"
                            data-search="<?= htmlspecialchars(
                                $book['title'] . ' ' . $book['author'] . ' ' . $book['category'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>"
                        >
                            <!-- Bìa minh họa, không phải bìa xuất bản -->
                            <div class="book-cover-area">
                                <img
    class="featured-book-cover"
    src="<?= htmlspecialchars($book['cover'], ENT_QUOTES, 'UTF-8') ?>"
    alt="Bìa sách <?= htmlspecialchars($book['title'], ENT_QUOTES, 'UTF-8') ?>"
    loading="lazy"
>
</div>

<!-- Thông tin & Tình trạng sách -->
                            <div class="book-information">
                                <p class="book-category">
                                    <?= htmlspecialchars(
                                        $book['category'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?> 
                                </p>

                                <h3>
                                    <?= htmlspecialchars(
                                        $book['title'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </h3>
                                
                                <p class="book-author">
                                    <?= htmlspecialchars(
                                        $book['author'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </p>

                                <?php if ($book['available'] > 0): ?>
                                    <span class="book-status">
                                        Còn
                                        <?= htmlspecialchars(
                                            (string) $book['available'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>
                                        bản
                                    </span>
                                <?php else: ?>
                                    <span class="book-status unavailable">
                                        Đang được mượn hết 
                                    </span>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?> 
                </div>
            <?php endif; ?>
        </section> 
    </main>

    <!-- Tương tác tìm kiếm mẫu -->
    <script src="/assets/js/home.js" defer></script> 
<?php require __DIR__ . '/../partials/footer.php'; ?>
</body>
</html>



