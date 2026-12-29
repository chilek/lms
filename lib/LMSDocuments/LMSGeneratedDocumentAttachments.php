<?php

class LMSGeneratedDocumentAttachments
{
    private array $temporaryFiles = [];

    public function generate(array $outputs): ?array
    {
        $files = [];
        foreach ($outputs as $output) {
            $file = tempnam(sys_get_temp_dir(), 'lms-document-attachment-');
            if ($file === false) {
                return null;
            }

            // Track only files created here, including a partially written output.
            $this->temporaryFiles[] = $file;
            $written = file_put_contents($file, $output['output']);
            if ($written === false
                || (is_string($output['output']) && $written !== strlen($output['output']))) {
                return null;
            }

            $md5sum = md5_file($file);
            if ($md5sum === false) {
                return null;
            }

            $path = DOC_DIR . DIRECTORY_SEPARATOR . substr($md5sum, 0, 2);
            $files[] = [
                'md5sum' => $md5sum,
                'type' => $output['content-type'],
                'filename' => $output['filename'],
                'name' => $output['filename'],
                'tmpname' => $file,
                'attachmenttype' => 1,
                'path' => $path,
                'newfile' => $path . DIRECTORY_SEPARATOR . $md5sum,
            ];
        }

        return $files;
    }

    public function __destruct()
    {
        foreach ($this->temporaryFiles as $file) {
            if (file_exists($file)) {
                @unlink($file);
            }
        }
    }
}
