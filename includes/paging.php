<?php
// paging.php: splits a long list into pages (NFR-07).

// page_count() says how many pages a list needs. An empty list still has one page.
function page_count($total, $perPage)
{
    $pages = ceil($total / $perPage);   // 101 people with 50 on a page: 2.02 becomes 3
    $pages = (int) $pages;
    if ($pages < 1) {
        $pages = 1;
    }
    return $pages;
}

// current_page() reads ?page=2 from the address and keeps it between 1 and the last page.
function current_page($pages)
{
    $page = 1;
    if (isset($_GET['page'])) {
        $page = (int) $_GET['page'];
    }
    if ($page > $pages) {
        $page = $pages;
    }
    if ($page < 1) {
        $page = 1;
    }
    return $page;
}

// show_page_links() prints the Previous and Next links under a list.
// $params holds the rest of the address, for example array('q' => 'gihan'), so a search is kept.
function show_page_links($fileName, $params, $page, $pages)
{
    if ($pages <= 1) {
        return;   // everything fits on one page
    }

    echo '<nav class="d-flex justify-content-between align-items-center my-3" aria-label="Pages">';

    if ($page > 1) {
        $params['page'] = $page - 1;
        // http_build_query() turns the array into q=gihan&page=1 and makes the values safe for an address
        echo '<a class="btn btn-sm btn-outline-primary" href="' . e($fileName . '?' . http_build_query($params)) . '">Previous</a>';
    } else {
        echo '<span></span>';   // keeps the middle text in the middle
    }

    echo '<span class="small text-muted">Page ' . e($page) . ' of ' . e($pages) . '</span>';

    if ($page < $pages) {
        $params['page'] = $page + 1;
        echo '<a class="btn btn-sm btn-outline-primary" href="' . e($fileName . '?' . http_build_query($params)) . '">Next</a>';
    } else {
        echo '<span></span>';
    }

    echo '</nav>';
}
