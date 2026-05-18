# phoebe-fb2-html

A simple FB2 to HTML reader/parser for PHP 5.3+ and PHP 8.x.

`phoebe-fb2-html` converts FictionBook 2.0 (`.fb2`) files into readable HTML for lightweight web-based reading interfaces.

It was designed for small digital libraries, local history projects, municipal library websites, and legacy PHP hosting environments.

## Features

- Converts FB2 body content to readable HTML
- Supports sections, titles, paragraphs, subtitles, poems, citations, epigraphs, annotations, tables, and inline formatting
- Supports embedded FB2 images from `<binary>`, including cover images
- Supports basic links and anchors
- Escapes text output for safer HTML rendering
- Works without external dependencies
- Compatible with old PHP hosting environments

## Requirements

- PHP 5.3+ or PHP 8.x
- `ext-xml` enabled
- UTF-8 encoded FB2 files

## Usage

Put `.fb2` files into one of the supported directories:

```text
books/
books/fb2/
proiz/{bookid}/fb2/
```

Example:
```
books/173.fb2
books/fb2/173.fb2
proiz/173/fb2/173.fb2
```

Open the reader:
```text
phoebe-5.php?bookid=173
```
or
```
phoebe-8.php?bookid=173
```

Open or download the raw FB2 file:
```text
phoebe-5.php?bookid=173&raw=1
```
```text
phoebe-8.php?bookid=173&raw=1
```

## Apache rewrite example
```
RewriteEngine On

RewriteRule ^proiz/([0-9]+)/read/?$ /readFB2.php?bookid=$1 [L,QSA]
RewriteRule ^proiz/([0-9]+)/fb2/?$ /readFB2.php?bookid=$1&raw=1 [L,QSA]
```

Then you can use:
```
/proiz/173/read/
/proiz/173/fb2/
```
## Supported FB2 elements

Currently supported or partially supported:

- body
- section
- title
- p
- subtitle
- empty-line
- strong
- emphasis
- epigraph
- cite
- text-author
- poem
- stanza
- v
- image
- binary
- a
- date
- sup
- sub
- strikethrough
- code
- table
- tr
- th
- td
- style
- annotation

## Limitations

This project is intentionally lightweight.

- It is not a full FB2 rendering engine.
- Footnotes from additional bodies such as ```html <body name="notes">``` are not fully implemented yet.
- Images are currently embedded as data: URI values by default.
- CSS from FB2 ```<stylesheet>``` is not interpreted.
- Metadata support is basic.
- Very large illustrated FB2 files may produce large HTML output.

## Security notes !!!
- Do not pass arbitrary file paths from user input.
- Use numeric IDs or another safe lookup mechanism.
- Serve files only from allowed directories.
- Text content is escaped before being inserted into HTML.
- Links should be filtered before rendering in production.
