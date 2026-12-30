<?php
// sorting.php: lets people sort a table by clicking a column heading.
//   report.php?event_id=3&sort=name&dir=desc

// current_sort() reads ?sort= and ?dir= from the address and gives back safe SQL for ORDER BY.
// $columns is the list of allowed sorts: the word in the address => the column in the database.
//
// A column name cannot be a :placeholder in a prepared statement, only a value can. So the text from the
// address never goes into the SQL. It is only used to pick one of our own column names from the list.
function current_sort($columns, $defaultName, $defaultDirection)
{
    $name = $defaultName;
    $direction = $defaultDirection;

    if (isset($_GET['sort']) && is_string($_GET['sort']) && isset($columns[$_GET['sort']])) {
        $name = $_GET['sort'];
        $direction = 'asc';
        if (isset($_GET['dir']) && $_GET['dir'] === 'desc') {
            $direction = 'desc';
        }
    }

    $sqlDirection = 'ASC';
    if ($direction === 'desc') {
        $sqlDirection = 'DESC';
    }

    return array(
        'name' => $name,
        'direction' => $direction,
        'sql' => $columns[$name] . ' ' . $sqlDirection,
    );
}

// show_sort_link() prints a column heading as a link. A second click on the same heading turns the order around.
// $params holds the rest of the address, as in show_page_links(), so a search is kept.
function show_sort_link($fileName, $params, $sort, $name, $text)
{
    $params['sort'] = $name;
    $params['dir'] = 'asc';
    $cssClass = 'sort-link';

    if ($sort['name'] === $name) {
        $cssClass = 'sort-link sorted-' . $sort['direction'];   // style.css adds the arrow
        if ($sort['direction'] === 'asc') {
            $params['dir'] = 'desc';
        }
    }

    echo '<a class="' . $cssClass . '" href="' . e($fileName . '?' . http_build_query($params)) . '">' . e($text) . '</a>';
}
