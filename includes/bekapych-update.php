<?php
/**
 * Обновление плагина с GitHub штатными средствами WordPress.
 * Новая версия на сайтах появляется, когда в ветке main номер Version в wpvivid-backuprestore.php больше установленного.
 * Репозиторий должен быть открытым. Его адрес записан в заголовке плагина, в строке Update URI.
 */
if (!defined('ABSPATH')) {
    die;
}

function bekapych_update_repo()
{
    $uri = get_file_data(WPVIVID_PLUGIN_DIR . '/wpvivid-backuprestore.php', array('uri' => 'Update URI'));
    return preg_match('~^https://github\.com/([\w.-]+/[\w.-]+?)/?$~D', $uri['uri'], $match) ? $match[1] : '';
}

/** Что сейчас лежит в репозитории: array('version', 'wp', 'php') или пусто, если GitHub не ответил. */
function bekapych_update_remote()
{
    $repo = bekapych_update_repo();
    if ($repo === '') {
        return array();
    }
    $answer = wp_safe_remote_get('https://raw.githubusercontent.com/' . $repo . '/main/wpvivid-backuprestore.php', array('timeout' => 8, 'limit_response_size' => 8192));
    if (is_wp_error($answer) || wp_remote_retrieve_response_code($answer) !== 200) {
        return array();
    }
    $found = array();
    foreach (array('version' => 'Version', 'wp' => 'Requires at least', 'php' => 'Requires PHP') as $key => $name) {
        $found[$key] = preg_match('/^[ \t*]*' . $name . ':[ \t]*(\d+(?:\.\d+)*)[ \t]*\r?$/mi', wp_remote_retrieve_body($answer), $match) ? $match[1] : '';
    }
    return $found['version'] === '' ? array() : $found;
}

/** Список изменений из репозитория: «## версия – дата» и строки «- что изменилось». */
function bekapych_update_changelog($repo)
{
    $answer = wp_safe_remote_get('https://raw.githubusercontent.com/' . $repo . '/main/CHANGELOG.md', array('timeout' => 8, 'limit_response_size' => 65536));
    if (is_wp_error($answer) || wp_remote_retrieve_response_code($answer) !== 200) {
        return '';
    }
    $html = '';
    $list = false;
    foreach (preg_split('/\r?\n/', wp_remote_retrieve_body($answer)) as $line) {
        $item = strpos($line, '- ') === 0;
        if ($item !== $list && ($item || trim($line) !== '')) {
            $html .= $item ? '<ul>' : '</ul>';
            $list = $item;
        }
        if ($item) {
            $html .= '<li>' . esc_html(substr($line, 2)) . '</li>';
        } elseif (strpos($line, '## ') === 0) {
            $html .= '<h4>' . esc_html(substr($line, 3)) . '</h4>';
        }
    }
    return $html . ($list ? '</ul>' : '');
}

add_filter('update_plugins_github.com', function ($update, $data, $file) {
    if ($file !== WPVIVID_PLUGIN_NAME) {
        return $update;
    }
    $remote = bekapych_update_remote();
    if (!$remote) {
        return $update;
    }
    $repo = bekapych_update_repo();
    return array(
        'slug' => 'bekapych',
        'version' => $remote['version'],
        'url' => 'https://github.com/' . $repo,
        'package' => 'https://github.com/' . $repo . '/archive/refs/heads/main.zip',
        'requires' => $remote['wp'],
        'requires_php' => $remote['php'],
    );
}, 10, 3);

// Окно «Детали» в списке плагинов
add_filter('plugins_api', function ($result, $action, $args) {
    if ($action !== 'plugin_information' || !isset($args->slug) || $args->slug !== 'bekapych') {
        return $result;
    }
    $remote = bekapych_update_remote();
    if (!$remote) {
        return new WP_Error('bekapych_update', 'GitHub не ответил. Попробуйте позже.');
    }
    $repo = bekapych_update_repo();
    return (object) array(
        'name' => 'Бэкапыч',
        'slug' => 'bekapych',
        'version' => $remote['version'],
        'requires' => $remote['wp'],
        'requires_php' => $remote['php'],
        'homepage' => 'https://github.com/' . $repo,
        'download_link' => 'https://github.com/' . $repo . '/archive/refs/heads/main.zip',
        'sections' => array('description' => '<p>Резервное копирование, восстановление и перенос сайтов WordPress. Все версии: <a href="' . esc_url('https://github.com/' . $repo . '/releases') . '" target="_blank" rel="noopener">на GitHub</a>.</p>') + array_filter(array('changelog' => bekapych_update_changelog($repo))),
    );
}, 10, 3);

// В архиве GitHub папка называется «репозиторий-main». Без переименования WordPress поставил бы плагин рядом, а прежний пропал бы
add_filter('upgrader_source_selection', function ($source, $remote_source, $upgrader, $extra = array()) {
    global $wp_filesystem;
    if (is_wp_error($source) || !isset($extra['plugin']) || $extra['plugin'] !== WPVIVID_PLUGIN_NAME) {
        return $source;
    }
    $main = trailingslashit($source) . 'wpvivid-backuprestore.php';
    $new = $wp_filesystem->exists($main) && preg_match('/^[ \t*]*Version:[ \t]*(\d+(?:\.\d+)*)/mi', (string) $wp_filesystem->get_contents($main), $match) ? $match[1] : '';
    if ($new === '' || version_compare($new, BCS_WPVIVID_FORK_VERSION, '<=')) {
        return new WP_Error('bekapych_update', 'В архиве с GitHub нет новой версии Бэкапыча. Установленная версия не изменена.');
    }
    $folder = dirname(WPVIVID_PLUGIN_NAME);
    if ($folder === '.' || basename($source) === $folder) {
        return $source;
    }
    $target = trailingslashit($remote_source) . $folder;
    if (!$wp_filesystem->move(untrailingslashit($source), $target, true)) {
        return new WP_Error('bekapych_update', 'Не удалось подготовить файлы новой версии. Установленная версия не изменена.');
    }
    return trailingslashit($target);
}, 10, 4);
