<?php

namespace App\Services;

/**
 * Sets the proofing language of a DOCX. pdf2docx starts from an en-US template and LibreOffice
 * uses the server's locale, so Word would otherwise spell-check Spanish text in another language.
 */
class DocxLanguage
{
    public function apply(string $path, string $language = 'es-CL'): void
    {
        $archive = new \ZipArchive;
        if ($archive->open($path) !== true) {
            throw new \RuntimeException('El motor no generó un documento Word válido.');
        }

        $parts = [];
        for ($index = 0; $index < $archive->numFiles; $index++) {
            $name = $archive->getNameIndex($index);
            if (preg_match('#^word/[^/]+\.xml$#', $name)) {
                $parts[] = $name;
            }
        }

        foreach ($parts as $name) {
            $xml = preg_replace('/(<w:(?:lang|themeFontLang)\s(?:[^>]*\s)?w:val=")[^"]*/', '${1}'.$language, $archive->getFromName($name), -1, $changed);
            if ($xml === null || ($changed > 0 && ! $archive->addFromString($name, $xml))) {
                $archive->unchangeAll();
                $archive->close();
                throw new \RuntimeException('No se pudo definir el idioma del documento Word.');
            }
        }

        if (! $archive->close()) {
            throw new \RuntimeException('No se pudo definir el idioma del documento Word.');
        }
    }
}
