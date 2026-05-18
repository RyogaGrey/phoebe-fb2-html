# phoebe-fb2-html
A simple FB2 to HTML reader/parser for PHP 5 and PHP 8

## Features

- Converts FB2 body content to readable HTML
- Supports sections, titles, paragraphs, poems, citations, epigraphs
- Supports embedded FB2 images from `<binary>`
- Escapes text output for safer HTML rendering
- Works without external dependencies

## Requirements
- PHP 5.0/8.0+
- ext-xml enabled

## Usage

Put `.fb2` files into:

```text
books/
books/fb2/
