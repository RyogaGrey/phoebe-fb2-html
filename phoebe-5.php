<?php
// =========================
// Phoebe fb2-html
// FB2 reader for PHP 5
// (Tested on PHP 5.3)
// =========================

$bookid = isset($_GET['bookid']) ? (int) $_GET['bookid'] : 0;
$raw = isset($_GET['raw']) ? 1 : 0;

if ($bookid <= 0) {
    header("HTTP/1.0 400 Bad Request");
    header("Content-Type: text/plain; charset=UTF-8");
    echo "Некорректный bookid";
    exit;
}

// ---- ищем FB2 ----
$paths = array(
    __DIR__ . "/books/fb2/" . $bookid . ".fb2",
    __DIR__ . "/books/" . $bookid . ".fb2"
);

$filepath = null;

foreach ($paths as $path) {
    if (is_file($path)) {
        $filepath = $path;
        break;
    }
}

if (!$filepath) {
    header("HTTP/1.0 404 Not Found");
    header("Content-Type: text/plain; charset=UTF-8");
    echo "FB2 file not found";
    exit;
}

// =========================
// RAW mode — FB2 as XML
// =========================

if ($raw) {
    header("Content-Type: application/xml; charset=UTF-8");
    header("Content-Length: " . filesize($filepath));
    header("Cache-Control: public, max-age=86400");
    readfile($filepath);
    exit;
}

// =========================
// HTML mode — FB2 parsing
// =========================

$result = parseFb2ToHtml($filepath);

if (!$result["success"]) {
    header("HTTP/1.0 500 Internal Server Error");
    header("Content-Type: text/plain; charset=UTF-8");
    echo $result["error"];
    exit;
}

$title = $result["title"] ? $result["title"] : "Чтение FB2";
$html = $result["html"];

?>

<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="utf-8">
    <title><?php echo fb2Escape($title); ?></title>

    <meta name="viewport" content="width=device-width, initial-scale=1">

    <style>
        html {
            font-size: 18px;
        }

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

        .reader-content p {
            margin: 0 0 1em;
        }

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
        .reader-content section:first-child h2:first-child {
            margin-top: 0;
        }

        .fb2-section {
            margin: 0;
        }

        .fb2-section-level-1 {
            margin-bottom: 2rem;
        }

        .fb2-annotation {
            margin: 1.5rem 0;
            padding: 1rem 1.25rem;
            background: #f7f1e5;
            border-left: 3px solid #c9b98f;
            font-size: 0.95em;
        }

        .empty-line {
            height: 1em;
        }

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

        .poem {
            margin: 1.5rem 0;
        }

        .stanza {
            margin: 0 0 1em;
        }

        .verse-line {
            margin: 0;
        }

        @media (max-width: 700px) {
            html {
                font-size: 17px;
            }

            .reader-shell {
                padding: 20px 12px 56px;
            }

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
            <a href="?bookid=<?php echo (int) $bookid; ?>&raw=1" target="_blank">Скачать / открыть FB2</a>
        </div>

        <main class="reader-content">
            <?php echo $html; ?>
        </main>
    </div>

</body>

</html>

<?php

// ======================================================
// FB2 → HTML parser
// PHP 5.3 compatible
// ======================================================

function parseFb2ToHtml($filepath)
{
    global $fb2_state;

    $parser = xml_parser_create("UTF-8");

    xml_parser_set_option($parser, XML_OPTION_CASE_FOLDING, false);
    xml_parser_set_option($parser, XML_OPTION_SKIP_WHITE, false);

    $fb2_state = array(
        "stack" => array(),
        "html" => "",

        "inBody" => false,
        "bodyDepth" => 0,

        "inTitle" => false,
        "titleDepth" => 0,
        "sectionDepth" => 0,

        "inDescription" => false,
        "inBookTitle" => false,
        "bookTitle" => "",

        "inBinary" => false,
        "currentBinaryId" => null,
        "currentBinaryType" => null,
        "currentBinaryData" => "",
        "binaries" => array(),

        "inCoverpage" => false,
        "coverImageId" => null
    );

    xml_set_element_handler($parser, "fb2StartElementHandler", "fb2EndElementHandler");
    xml_set_character_data_handler($parser, "fb2CharDataHandler");

    $xml = file_get_contents($filepath);

    if ($xml === false) {
        xml_parser_free($parser);

        return array(
            "success" => false,
            "error" => "Не удалось прочитать файл.",
            "html" => "",
            "title" => ""
        );
    }

    if (!xml_parse($parser, $xml, true)) {
        $error = sprintf(
            "Ошибка XML: %s в строке %d",
            xml_error_string(xml_get_error_code($parser)),
            xml_get_current_line_number($parser)
        );

        xml_parser_free($parser);

        return array(
            "success" => false,
            "error" => $error,
            "html" => "",
            "title" => ""
        );
    }

    xml_parser_free($parser);

    $html = $fb2_state["html"];

    // Cover
    if ($fb2_state["coverImageId"] !== null) {
        $coverHtml = fb2MakeImageHtml($fb2_state["coverImageId"], $fb2_state["binaries"], "fb2-cover");

        if ($coverHtml !== "") {
            $html = "<div class=\"fb2-cover-wrap\">\n" . $coverHtml . "</div>\n" . $html;
        }
    }

    // Images embedded in the body
    $html = preg_replace_callback(
        '/%%FB2_IMAGE:([^%]+)%%/',
        "fb2ReplaceImagePlaceholder",
        $html
    );

    return array(
        "success" => true,
        "error" => "",
        "html" => $html,
        "title" => trim($fb2_state["bookTitle"])
    );
}

function fb2StartElementHandler($parser, $name, $attrs)
{
    global $fb2_state;
    fb2StartElement($parser, $name, $attrs, $fb2_state);
}

function fb2EndElementHandler($parser, $name)
{
    global $fb2_state;
    fb2EndElement($parser, $name, $fb2_state);
}

function fb2CharDataHandler($parser, $data)
{
    global $fb2_state;
    fb2CharData($parser, $data, $fb2_state);
}

function fb2StartElement($parser, $name, $attrs, &$state)
{
    $state["stack"][] = $name;

    if ($name === "description") {
        $state["inDescription"] = true;
        return;
    }

    if ($state["inDescription"] && $name === "book-title") {
        $state["inBookTitle"] = true;
        return;
    }

    if ($name === "coverpage") {
        $state["inCoverpage"] = true;
        return;
    }

    if ($name === "image") {
        $href = fb2GetImageHref($attrs);
        $imageId = fb2NormalizeImageId($href);

        if ($state["inCoverpage"] && $imageId !== null) {
            $state["coverImageId"] = $imageId;
            return;
        }

        if ($state["inBody"] && $imageId !== null) {
            $state["html"] .= "%%FB2_IMAGE:" . rawurlencode($imageId) . "%%";
            return;
        }
    }

    if ($name === "binary") {
        $state["inBinary"] = true;
        $state["currentBinaryId"] = isset($attrs["id"]) ? $attrs["id"] : null;
        $state["currentBinaryType"] = isset($attrs["content-type"]) ? $attrs["content-type"] : "application/octet-stream";
        $state["currentBinaryData"] = "";
        return;
    }

    if ($name === "body") {
        $state["inBody"] = true;
        $state["bodyDepth"]++;
        return;
    }

    if (!$state["inBody"] || $state["inBinary"]) {
        return;
    }

    switch ($name) {
        case "section":
            $state["sectionDepth"]++;
            $level = $state["sectionDepth"];

            $idAttr = "";
            if (isset($attrs["id"])) {
                $idAttr = " id=\"" . fb2Escape($attrs["id"]) . "\"";
            }

            $state["html"] .= "<section" . $idAttr . " class=\"fb2-section fb2-section-level-" . (int) $level . "\">\n";
            break;

        case "title":
            $state["inTitle"] = true;
            $state["titleDepth"]++;

            $level = min(max($state["sectionDepth"], 2), 6);
            $state["html"] .= "<h" . (int) $level . ">";
            break;

        case "p":
            if (!$state["inTitle"]) {
                $idAttr = "";
                if (isset($attrs["id"])) {
                    $idAttr = " id=\"" . fb2Escape($attrs["id"]) . "\"";
                }

                $state["html"] .= "<p" . $idAttr . ">";
            }
            break;

        case "subtitle":
            $state["html"] .= "<h3>";
            break;

        case "empty-line":
            $state["html"] .= "<div class=\"empty-line\"></div>\n";
            break;

        case "emphasis":
            $state["html"] .= "<em>";
            break;

        case "strong":
            $state["html"] .= "<strong>";
            break;

        case "epigraph":
            $state["html"] .= "<blockquote class=\"epigraph\">\n";
            break;

        case "cite":
            $state["html"] .= "<blockquote class=\"cite\">\n";
            break;

        case "text-author":
            $state["html"] .= "<footer class=\"text-author\">";
            break;

        case "poem":
            $state["html"] .= "<div class=\"poem\">\n";
            break;

        case "stanza":
            $state["html"] .= "<div class=\"stanza\">\n";
            break;

        case "v":
            $state["html"] .= "<div class=\"verse-line\">";
            break;

        case "a":
            $href = fb2GetHref($attrs);

            if ($href !== null) {
                $state["html"] .= "<a href=\"" . fb2Escape($href) . "\">";
            } else {
                $state["html"] .= "<a>";
            }
            break;

        case "date":
            $state["html"] .= "<span class=\"fb2-date\">";
            break;

        case "sup":
            $state["html"] .= "<sup>";
            break;

        case "sub":
            $state["html"] .= "<sub>";
            break;

        case "strikethrough":
            $state["html"] .= "<s>";
            break;

        case "code":
            $state["html"] .= "<code>";
            break;

        case "table":
            $state["html"] .= "<table class=\"fb2-table\">\n";
            break;

        case "tr":
            $state["html"] .= "<tr>";
            break;

        case "th":
            $state["html"] .= "<th" . fb2TableCellAttrs($attrs) . ">";
            break;

        case "td":
            $state["html"] .= "<td" . fb2TableCellAttrs($attrs) . ">";
            break;

        case "style":
            $className = isset($attrs["name"]) ? $attrs["name"] : "";
            $state["html"] .= "<span class=\"fb2-style " . fb2Escape($className) . "\">";
            break;

        case "annotation":
            $state["html"] .= "<div class=\"fb2-annotation\">\n";
            break;
    }
}

function fb2EndElement($parser, $name, &$state)
{
    if ($name === "book-title") {
        $state["inBookTitle"] = false;
        array_pop($state["stack"]);
        return;
    }

    if ($name === "description") {
        $state["inDescription"] = false;
        array_pop($state["stack"]);
        return;
    }

    if ($name === "coverpage") {
        $state["inCoverpage"] = false;
        array_pop($state["stack"]);
        return;
    }

    if ($name === "binary") {
        if ($state["currentBinaryId"] !== null) {
            $state["binaries"][$state["currentBinaryId"]] = array(
                "content_type" => $state["currentBinaryType"] ? $state["currentBinaryType"] : "application/octet-stream",
                "data" => preg_replace('/\s+/', '', $state["currentBinaryData"])
            );
        }

        $state["inBinary"] = false;
        $state["currentBinaryId"] = null;
        $state["currentBinaryType"] = null;
        $state["currentBinaryData"] = "";

        array_pop($state["stack"]);
        return;
    }

    if ($state["inBody"] && !$state["inBinary"]) {
        switch ($name) {
            case "section":
                $state["html"] .= "</section>\n";
                $state["sectionDepth"]--;
                break;

            case "title":
                $level = min(max($state["sectionDepth"], 2), 6);
                $state["html"] .= "</h" . (int) $level . ">\n";

                $state["titleDepth"]--;

                if ($state["titleDepth"] <= 0) {
                    $state["inTitle"] = false;
                    $state["titleDepth"] = 0;
                }
                break;

            case "p":
                if (!$state["inTitle"]) {
                    $state["html"] .= "</p>\n";
                }
                break;

            case "subtitle":
                $state["html"] .= "</h3>\n";
                break;

            case "emphasis":
                $state["html"] .= "</em>";
                break;

            case "strong":
                $state["html"] .= "</strong>";
                break;

            case "epigraph":
                $state["html"] .= "</blockquote>\n";
                break;

            case "cite":
                $state["html"] .= "</blockquote>\n";
                break;

            case "text-author":
                $state["html"] .= "</footer>\n";
                break;

            case "poem":
                $state["html"] .= "</div>\n";
                break;

            case "stanza":
                $state["html"] .= "</div>\n";
                break;

            case "v":
                $state["html"] .= "</div>\n";
                break;

            case "a":
                $state["html"] .= "</a>";
                break;

            case "date":
                $state["html"] .= "</span>";
                break;

            case "sup":
                $state["html"] .= "</sup>";
                break;

            case "sub":
                $state["html"] .= "</sub>";
                break;

            case "strikethrough":
                $state["html"] .= "</s>";
                break;

            case "code":
                $state["html"] .= "</code>";
                break;

            case "table":
                $state["html"] .= "</table>\n";
                break;

            case "tr":
                $state["html"] .= "</tr>\n";
                break;

            case "th":
                $state["html"] .= "</th>";
                break;

            case "td":
                $state["html"] .= "</td>";
                break;

            case "style":
                $state["html"] .= "</span>";
                break;

            case "annotation":
                $state["html"] .= "</div>\n";
                break;
        }
    }

    if ($name === "body") {
        $state["bodyDepth"]--;

        if ($state["bodyDepth"] <= 0) {
            $state["inBody"] = false;
            $state["bodyDepth"] = 0;
        }
    }

    array_pop($state["stack"]);
}

function fb2CharData($parser, $data, &$state)
{
    if ($state["inBinary"]) {
        $state["currentBinaryData"] .= $data;
        return;
    }

    if ($state["inBookTitle"]) {
        $state["bookTitle"] .= $data;
        return;
    }

    if (!$state["inBody"]) {
        return;
    }

    if (trim($data) !== '') {
        $state["html"] .= fb2Escape($data);
    }
}

function fb2GetImageHref($attrs)
{
    $keys = array("l:href", "xlink:href", "href");

    foreach ($keys as $key) {
        if (isset($attrs[$key])) {
            return $attrs[$key];
        }
    }

    return null;
}

function fb2GetHref($attrs)
{
    $keys = array("l:href", "xlink:href", "href");

    foreach ($keys as $key) {
        if (isset($attrs[$key])) {
            return $attrs[$key];
        }
    }

    return null;
}

function fb2NormalizeImageId($href)
{
    if ($href === null) {
        return null;
    }

    return ltrim($href, "#");
}

function fb2TableCellAttrs($attrs)
{
    $out = "";

    if (isset($attrs["id"])) {
        $out .= " id=\"" . fb2Escape($attrs["id"]) . "\"";
    }

    if (isset($attrs["colspan"]) && (int) $attrs["colspan"] > 1) {
        $out .= " colspan=\"" . (int) $attrs["colspan"] . "\"";
    }

    if (isset($attrs["rowspan"]) && (int) $attrs["rowspan"] > 1) {
        $out .= " rowspan=\"" . (int) $attrs["rowspan"] . "\"";
    }

    if (isset($attrs["align"])) {
        $align = $attrs["align"];
        if (in_array($align, array("left", "right", "center"), true)) {
            $out .= " style=\"text-align:" . fb2Escape($align) . "\"";
        }
    }

    if (isset($attrs["valign"])) {
        $valign = $attrs["valign"];
        if (in_array($valign, array("top", "middle", "bottom"), true)) {
            $out .= " vertical-align=\"" . fb2Escape($valign) . "\"";
        }
    }

    return $out;
}

function fb2MakeImageHtml($imageId, $binaries, $class)
{
    if (!isset($binaries[$imageId])) {
        return "";
    }

    $contentType = $binaries[$imageId]["content_type"];
    $data = $binaries[$imageId]["data"];

    $allowedTypes = array(
        "image/jpeg",
        "image/png",
        "image/gif",
        "image/webp"
    );

    if (!in_array($contentType, $allowedTypes, true)) {
        return "";
    }

    if ($data === '') {
        return "";
    }

    $safeContentType = fb2Escape($contentType);
    $safeClass = fb2Escape($class);

    return "<img class=\"" . $safeClass . "\" src=\"data:" . $safeContentType . ";base64," . $data . "\" alt=\"\" loading=\"lazy\">\n";
}

function fb2ReplaceImagePlaceholder($matches)
{
    global $fb2_state;

    $imageId = rawurldecode($matches[1]);

    return fb2MakeImageHtml($imageId, $fb2_state["binaries"], "fb2-image");
}

function fb2Escape($text)
{
    return htmlspecialchars($text, ENT_QUOTES, "UTF-8");
}
?>
