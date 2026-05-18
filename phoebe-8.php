<?php

declare(strict_types=1);

// =========================
// FB2 reader for PHP 8+
// FB2 -> HTML
// =========================

$bookId = filter_input(INPUT_GET, 'bookid', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
$raw = filter_has_var(INPUT_GET, 'raw');

if (!$bookId) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Некорректный bookid';
    $bookId = 173;
    exit;
}

$paths = [
    __DIR__ . DIRECTORY_SEPARATOR . 'books' . DIRECTORY_SEPARATOR . 'fb2' . DIRECTORY_SEPARATOR . $bookId . '.fb2',
    __DIR__ . DIRECTORY_SEPARATOR . 'books' . DIRECTORY_SEPARATOR . $bookId . '.fb2',
];

$filepath = null;
foreach ($paths as $path) {
    if (is_file($path) && is_readable($path)) {
        $filepath = $path;
        break;
    }
}

if ($filepath === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'FB2 file not found';
    exit;
}

if ($raw) {
    header('Content-Type: application/xml; charset=UTF-8');
    header('Content-Length: ' . (string) filesize($filepath));
    header('Cache-Control: public, max-age=86400');
    readfile($filepath);
    exit;
}

$result = Fb2Reader::parseFile($filepath);

if (!$result['success']) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo $result['error'];
    exit;
}

$title = $result['title'] !== '' ? $result['title'] : 'Чтение FB2';
$html = $result['html'];

?><!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <title><?= fb2_escape($title) ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <style>
        html { font-size: 18px; }
        body {
            margin: 0;
            background: #f3f0e8;
            color: #242424;
            font-family: Georgia, "Times New Roman", serif;
            line-height: 1.65;
        }
        .reader-shell {
            max-width: 820px;
            margin: 0 auto;
            padding: 32px 20px 80px;
        }
        .reader-toolbar {
            position: sticky;
            top: 0;
            z-index: 10;
            margin: -32px -20px 32px;
            padding: 12px 20px;
            background: #f3f0e8;
            border-bottom: 1px solid rgba(0, 0, 0, 0.08);
            font-family: Arial, Helvetica, sans-serif;
        }
        .reader-toolbar a {
            color: #333;
            text-decoration: none;
            font-size: 14px;
        }
        .reader-content {
            background: #fffdf8;
            padding: 48px 56px;
            box-shadow: 0 12px 36px rgba(0, 0, 0, 0.08);
            border-radius: 12px;
        }
        .reader-content p { margin: 0 0 1em; }
        .reader-content h1,
        .reader-content h2,
        .reader-content h3,
        .reader-content h4,
        .reader-content h5,
        .reader-content h6 {
            font-family: Arial, Helvetica, sans-serif;
            line-height: 1.25;
            margin: 2em 0 1em;
        }
        .reader-content h2:first-child,
        .reader-content section:first-child h2:first-child { margin-top: 0; }
        .fb2-section { margin: 0; }
        .fb2-section-level-1 { margin-bottom: 2rem; }
        .fb2-annotation {
            margin: 1.5rem 0;
            padding: 1rem 1.25rem;
            background: #f7f1e5;
            border-left: 3px solid #c9b98f;
            font-size: 0.95em;
        }
        .empty-line { height: 1em; }
        .epigraph,
        .cite {
            margin: 1.5rem 0 2rem;
            padding-left: 1.5rem;
            border-left: 3px solid #c9c1b4;
            font-style: italic;
            color: #444;
        }
        .text-author {
            display: block;
            margin-top: 0.75rem;
            text-align: right;
            font-style: normal;
        }
        .fb2-cover-wrap {
            text-align: center;
            margin: 0 0 3rem;
        }
        .fb2-cover {
            max-width: 320px;
            width: 100%;
            height: auto;
            box-shadow: 0 10px 28px rgba(0, 0, 0, 0.22);
            border-radius: 6px;
        }
        .fb2-image {
            display: block;
            max-width: 100%;
            height: auto;
            margin: 1.5rem auto;
        }
        .poem { margin: 1.5rem 0; }
        .stanza { margin: 0 0 1em; }
        .verse-line { margin: 0; }
        .fb2-table {
            border-collapse: collapse;
            width: 100%;
            margin: 1.5rem 0;
        }
        .fb2-table th,
        .fb2-table td {
            border: 1px solid #ddd;
            padding: 0.35rem 0.5rem;
        }
        @media (max-width: 700px) {
            html { font-size: 17px; }
            .reader-shell { padding: 20px 12px 56px; }
            .reader-toolbar {
                margin: -20px -12px 20px;
                padding: 10px 12px;
            }
            .reader-content {
                padding: 28px 20px;
                border-radius: 8px;
            }
        }
    </style>
</head>
<body>
    <div class="reader-shell">
        <div class="reader-toolbar">
            <a href="?bookid=<?= (int) $bookId ?>&amp;raw=1" target="_blank" rel="noopener">Скачать / открыть FB2</a>
        </div>

        <main class="reader-content">
            <?= $html ?>
        </main>
    </div>
</body>
</html>

<?php

final class Fb2Reader
{
    /** @var array<string,mixed> */
    private array $state = [];

    /** @return array{success:bool,error:string,html:string,title:string} */
    public static function parseFile(string $filepath): array
    {
        $reader = new self();
        return $reader->parse($filepath);
    }

    private function __construct()
    {
        $this->state = [
            'stack' => [],
            'html' => '',

            'inBody' => false,
            'bodyDepth' => 0,

            'inTitle' => false,
            'titleDepth' => 0,
            'sectionDepth' => 0,

            'inDescription' => false,
            'inBookTitle' => false,
            'bookTitle' => '',

            'inBinary' => false,
            'currentBinaryId' => null,
            'currentBinaryType' => null,
            'currentBinaryData' => '',
            'binaries' => [],

            'inCoverpage' => false,
            'coverImageId' => null,
        ];
    }

    /** @return array{success:bool,error:string,html:string,title:string} */
    private function parse(string $filepath): array
    {
        if (!is_readable($filepath)) {
            return $this->error('Не удалось прочитать файл.');
        }

        $xml = file_get_contents($filepath);
        if ($xml === false) {
            return $this->error('Не удалось прочитать файл.');
        }

        $parser = xml_parser_create('UTF-8');
        xml_parser_set_option($parser, XML_OPTION_CASE_FOLDING, false);
        xml_parser_set_option($parser, XML_OPTION_SKIP_WHITE, false);

        xml_set_element_handler($parser, [$this, 'startElement'], [$this, 'endElement']);
        xml_set_character_data_handler($parser, [$this, 'charData']);

        if (!xml_parse($parser, $xml, true)) {
            $error = sprintf(
                'Ошибка XML: %s в строке %d',
                xml_error_string(xml_get_error_code($parser)),
                xml_get_current_line_number($parser)
            );
            xml_parser_free($parser);
            return $this->error($error);
        }

        xml_parser_free($parser);

        $html = $this->state['html'];

        if ($this->state['coverImageId'] !== null) {
            $coverHtml = $this->makeImageHtml((string) $this->state['coverImageId'], 'fb2-cover');
            if ($coverHtml !== '') {
                $html = "<div class=\"fb2-cover-wrap\">\n" . $coverHtml . "</div>\n" . $html;
            }
        }

        $html = preg_replace_callback(
            '/%%FB2_IMAGE:([^%]+)%%/',
            fn(array $matches): string => $this->makeImageHtml(rawurldecode($matches[1]), 'fb2-image'),
            $html
        ) ?? $html;

        return [
            'success' => true,
            'error' => '',
            'html' => $html,
            'title' => trim((string) $this->state['bookTitle']),
        ];
    }

    /** @return array{success:bool,error:string,html:string,title:string} */
    private function error(string $message): array
    {
        return [
            'success' => false,
            'error' => $message,
            'html' => '',
            'title' => '',
        ];
    }

    /** @param array<string,string> $attrs */
    public function startElement($parser, string $name, array $attrs): void
    {
        $this->state['stack'][] = $name;

        if ($name === 'description') {
            $this->state['inDescription'] = true;
            return;
        }

        if ($this->state['inDescription'] && $name === 'book-title') {
            $this->state['inBookTitle'] = true;
            return;
        }

        if ($name === 'coverpage') {
            $this->state['inCoverpage'] = true;
            return;
        }

        if ($name === 'image') {
            $href = $this->getHref($attrs);
            $imageId = $this->normalizeImageId($href);

            if ($this->state['inCoverpage'] && $imageId !== null) {
                $this->state['coverImageId'] = $imageId;
                return;
            }

            if ($this->state['inBody'] && $imageId !== null) {
                $this->state['html'] .= '%%FB2_IMAGE:' . rawurlencode($imageId) . '%%';
                return;
            }
        }

        if ($name === 'binary') {
            $this->state['inBinary'] = true;
            $this->state['currentBinaryId'] = $attrs['id'] ?? null;
            $this->state['currentBinaryType'] = $attrs['content-type'] ?? 'application/octet-stream';
            $this->state['currentBinaryData'] = '';
            return;
        }

        if ($name === 'body') {
            $this->state['inBody'] = true;
            $this->state['bodyDepth']++;
            return;
        }

        if (!$this->state['inBody'] || $this->state['inBinary']) {
            return;
        }

        switch ($name) {
            case 'section':
                $this->state['sectionDepth']++;
                $level = (int) $this->state['sectionDepth'];
                $idAttr = isset($attrs['id']) ? ' id="' . fb2_escape($attrs['id']) . '"' : '';
                $this->state['html'] .= '<section' . $idAttr . ' class="fb2-section fb2-section-level-' . $level . '">' . "\n";
                break;

            case 'title':
                $this->state['inTitle'] = true;
                $this->state['titleDepth']++;
                $level = min(max((int) $this->state['sectionDepth'], 2), 6);
                $this->state['html'] .= '<h' . $level . '>';
                break;

            case 'p':
                if (!$this->state['inTitle']) {
                    $idAttr = isset($attrs['id']) ? ' id="' . fb2_escape($attrs['id']) . '"' : '';
                    $this->state['html'] .= '<p' . $idAttr . '>';
                }
                break;

            case 'subtitle':
                $this->state['html'] .= '<h3>';
                break;

            case 'empty-line':
                $this->state['html'] .= '<div class="empty-line"></div>' . "\n";
                break;

            case 'emphasis':
                $this->state['html'] .= '<em>';
                break;

            case 'strong':
                $this->state['html'] .= '<strong>';
                break;

            case 'epigraph':
                $this->state['html'] .= '<blockquote class="epigraph">' . "\n";
                break;

            case 'cite':
                $this->state['html'] .= '<blockquote class="cite">' . "\n";
                break;

            case 'text-author':
                $this->state['html'] .= '<footer class="text-author">';
                break;

            case 'poem':
                $this->state['html'] .= '<div class="poem">' . "\n";
                break;

            case 'stanza':
                $this->state['html'] .= '<div class="stanza">' . "\n";
                break;

            case 'v':
                $this->state['html'] .= '<div class="verse-line">';
                break;

            case 'a':
                $href = $this->sanitizeHref($this->getHref($attrs));
                $this->state['html'] .= $href !== null
                    ? '<a href="' . fb2_escape($href) . '">'
                    : '<a>';
                break;

            case 'date':
                $this->state['html'] .= '<span class="fb2-date">';
                break;

            case 'sup':
                $this->state['html'] .= '<sup>';
                break;

            case 'sub':
                $this->state['html'] .= '<sub>';
                break;

            case 'strikethrough':
                $this->state['html'] .= '<s>';
                break;

            case 'code':
                $this->state['html'] .= '<code>';
                break;

            case 'table':
                $this->state['html'] .= '<table class="fb2-table">' . "\n";
                break;

            case 'tr':
                $this->state['html'] .= '<tr>';
                break;

            case 'th':
                $this->state['html'] .= '<th' . $this->tableCellAttrs($attrs) . '>';
                break;

            case 'td':
                $this->state['html'] .= '<td' . $this->tableCellAttrs($attrs) . '>';
                break;

            case 'style':
                $className = isset($attrs['name']) ? preg_replace('/[^a-zA-Z0-9_-]/', '', $attrs['name']) : '';
                $this->state['html'] .= '<span class="fb2-style ' . fb2_escape((string) $className) . '">';
                break;

            case 'annotation':
                $this->state['html'] .= '<div class="fb2-annotation">' . "\n";
                break;
        }
    }

    public function endElement($parser, string $name): void
    {
        if ($name === 'book-title') {
            $this->state['inBookTitle'] = false;
            array_pop($this->state['stack']);
            return;
        }

        if ($name === 'description') {
            $this->state['inDescription'] = false;
            array_pop($this->state['stack']);
            return;
        }

        if ($name === 'coverpage') {
            $this->state['inCoverpage'] = false;
            array_pop($this->state['stack']);
            return;
        }

        if ($name === 'binary') {
            if ($this->state['currentBinaryId'] !== null) {
                $this->state['binaries'][(string) $this->state['currentBinaryId']] = [
                    'content_type' => $this->state['currentBinaryType'] ?: 'application/octet-stream',
                    'data' => preg_replace('/\s+/', '', (string) $this->state['currentBinaryData']),
                ];
            }

            $this->state['inBinary'] = false;
            $this->state['currentBinaryId'] = null;
            $this->state['currentBinaryType'] = null;
            $this->state['currentBinaryData'] = '';

            array_pop($this->state['stack']);
            return;
        }

        if ($this->state['inBody'] && !$this->state['inBinary']) {
            switch ($name) {
                case 'section':
                    $this->state['html'] .= '</section>' . "\n";
                    $this->state['sectionDepth']--;
                    break;

                case 'title':
                    $level = min(max((int) $this->state['sectionDepth'], 2), 6);
                    $this->state['html'] .= '</h' . $level . '>' . "\n";
                    $this->state['titleDepth']--;

                    if ($this->state['titleDepth'] <= 0) {
                        $this->state['inTitle'] = false;
                        $this->state['titleDepth'] = 0;
                    }
                    break;

                case 'p':
                    if (!$this->state['inTitle']) {
                        $this->state['html'] .= '</p>' . "\n";
                    }
                    break;

                case 'subtitle':
                    $this->state['html'] .= '</h3>' . "\n";
                    break;

                case 'emphasis':
                    $this->state['html'] .= '</em>';
                    break;

                case 'strong':
                    $this->state['html'] .= '</strong>';
                    break;

                case 'epigraph':
                case 'cite':
                    $this->state['html'] .= '</blockquote>' . "\n";
                    break;

                case 'text-author':
                    $this->state['html'] .= '</footer>' . "\n";
                    break;

                case 'poem':
                case 'stanza':
                case 'v':
                    $this->state['html'] .= '</div>' . "\n";
                    break;

                case 'a':
                    $this->state['html'] .= '</a>';
                    break;

                case 'date':
                    $this->state['html'] .= '</span>';
                    break;

                case 'sup':
                    $this->state['html'] .= '</sup>';
                    break;

                case 'sub':
                    $this->state['html'] .= '</sub>';
                    break;

                case 'strikethrough':
                    $this->state['html'] .= '</s>';
                    break;

                case 'code':
                    $this->state['html'] .= '</code>';
                    break;

                case 'table':
                    $this->state['html'] .= '</table>' . "\n";
                    break;

                case 'tr':
                    $this->state['html'] .= '</tr>' . "\n";
                    break;

                case 'th':
                    $this->state['html'] .= '</th>';
                    break;

                case 'td':
                    $this->state['html'] .= '</td>';
                    break;

                case 'style':
                    $this->state['html'] .= '</span>';
                    break;

                case 'annotation':
                    $this->state['html'] .= '</div>' . "\n";
                    break;
            }
        }

        if ($name === 'body') {
            $this->state['bodyDepth']--;

            if ($this->state['bodyDepth'] <= 0) {
                $this->state['inBody'] = false;
                $this->state['bodyDepth'] = 0;
            }
        }

        array_pop($this->state['stack']);
    }

    public function charData($parser, string $data): void
    {
        if ($this->state['inBinary']) {
            $this->state['currentBinaryData'] .= $data;
            return;
        }

        if ($this->state['inBookTitle']) {
            $this->state['bookTitle'] .= $data;
            return;
        }

        if (!$this->state['inBody']) {
            return;
        }

        if (trim($data) !== '') {
            $this->state['html'] .= fb2_escape($data);
        }
    }

    /** @param array<string,string> $attrs */
    private function getHref(array $attrs): ?string
    {
        foreach (['l:href', 'xlink:href', 'href'] as $key) {
            if (isset($attrs[$key])) {
                return $attrs[$key];
            }
        }

        return null;
    }

    private function normalizeImageId(?string $href): ?string
    {
        if ($href === null) {
            return null;
        }

        return ltrim($href, '#');
    }

    private function sanitizeHref(?string $href): ?string
    {
        if ($href === null || $href === '') {
            return null;
        }

        // В FB2 часто бывают локальные ссылки #note1. Внешние оставляем только http/https/mailto.
        if ($href[0] === '#') {
            return $href;
        }

        $scheme = parse_url($href, PHP_URL_SCHEME);
        if ($scheme === null) {
            return $href;
        }

        $scheme = strtolower((string) $scheme);
        return in_array($scheme, ['http', 'https', 'mailto'], true) ? $href : null;
    }

    /** @param array<string,string> $attrs */
    private function tableCellAttrs(array $attrs): string
    {
        $out = '';

        if (isset($attrs['id'])) {
            $out .= ' id="' . fb2_escape($attrs['id']) . '"';
        }

        if (isset($attrs['colspan']) && (int) $attrs['colspan'] > 1) {
            $out .= ' colspan="' . (int) $attrs['colspan'] . '"';
        }

        if (isset($attrs['rowspan']) && (int) $attrs['rowspan'] > 1) {
            $out .= ' rowspan="' . (int) $attrs['rowspan'] . '"';
        }

        $style = [];

        if (isset($attrs['align']) && in_array($attrs['align'], ['left', 'right', 'center', 'justify'], true)) {
            $style[] = 'text-align:' . $attrs['align'];
        }

        if (isset($attrs['valign']) && in_array($attrs['valign'], ['top', 'middle', 'bottom'], true)) {
            $style[] = 'vertical-align:' . $attrs['valign'];
        }

        if ($style !== []) {
            $out .= ' style="' . fb2_escape(implode(';', $style)) . '"';
        }

        return $out;
    }

    private function makeImageHtml(string $imageId, string $class): string
    {
        if (!isset($this->state['binaries'][$imageId])) {
            return '';
        }

        $binary = $this->state['binaries'][$imageId];
        $contentType = (string) $binary['content_type'];
        $data = (string) $binary['data'];

        $allowedTypes = [
            'image/jpeg',
            'image/png',
            'image/gif',
            'image/webp',
        ];

        if (!in_array($contentType, $allowedTypes, true) || $data === '') {
            return '';
        }

        return '<img class="' . fb2_escape($class) . '" src="data:' . fb2_escape($contentType) . ';base64,' . $data . '" alt="" loading="lazy">' . "\n";
    }
}

function fb2_escape(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
