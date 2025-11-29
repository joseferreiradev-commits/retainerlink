<?php
/**
 * PDF Integrity Checker
 * Validates PDF files and handles recovery scenarios
 */

class PDFIntegrityChecker {
    private $logger;
    
    // Valid PDF magic bytes
    private const PDF_HEADER = '%PDF-';
    
    public function __construct($logger = null) {
        if ($logger) {
            $this->logger = $logger;
        }
    }
    
    /**
     * Check if PDF file exists and is valid
     */
    public function isValidPDF($filePath) {
        // Check if file exists
        if (!file_exists($filePath)) {
            if ($this->logger) {
                $this->logger->warning("PDF file not found: $filePath", Logger::CATEGORY_PDF, []);
            }
            return false;
        }
        
        // Check if file is readable
        if (!is_readable($filePath)) {
            if ($this->logger) {
                $this->logger->warning("PDF file not readable: $filePath", Logger::CATEGORY_PDF, []);
            }
            return false;
        }
        
        // Check file size (should be > 100 bytes for valid PDF)
        $fileSize = filesize($filePath);
        if ($fileSize < 100) {
            if ($this->logger) {
                $this->logger->warning("PDF file too small ($fileSize bytes): $filePath", Logger::CATEGORY_PDF, []);
            }
            return false;
        }
        
        // Check PDF magic bytes
        if (!$this->hasPDFHeader($filePath)) {
            if ($this->logger) {
                $this->logger->warning("Invalid PDF header: $filePath", Logger::CATEGORY_PDF, []);
            }
            return false;
        }
        
        return true;
    }
    
    /**
     * Check if file has valid PDF header
     */
    private function hasPDFHeader($filePath) {
        $handle = fopen($filePath, 'rb');
        if ($handle === false) {
            return false;
        }
        
        $header = fread($handle, 10);
        fclose($handle);
        
        return strpos($header, self::PDF_HEADER) === 0;
    }
    
    /**
     * Get file size in human readable format
     */
    public function getFileSizeFormatted($filePath) {
        if (!file_exists($filePath)) {
            return 'N/A';
        }
        
        $bytes = filesize($filePath);
        $units = ['B', 'KB', 'MB', 'GB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= (1 << (10 * $pow));
        
        return round($bytes, 1) . ' ' . $units[$pow];
    }
    
    /**
     * Fix file permissions
     */
    public function fixFilePermissions($filePath) {
        if (!file_exists($filePath)) {
            return false;
        }
        
        try {
            chmod($filePath, 0644);
            if ($this->logger) {
                $this->logger->info("Fixed file permissions: $filePath", Logger::CATEGORY_PDF, []);
            }
            return true;
        } catch (Exception $e) {
            if ($this->logger) {
                $this->logger->error("Failed to fix permissions: " . $e->getMessage(), Logger::CATEGORY_PDF, []);
            }
            return false;
        }
    }
    
    /**
     * Fix directory permissions
     */
    public function fixDirectoryPermissions($dirPath) {
        if (!is_dir($dirPath)) {
            return false;
        }
        
        try {
            chmod($dirPath, 0755);
            if ($this->logger) {
                $this->logger->info("Fixed directory permissions: $dirPath", Logger::CATEGORY_PDF, []);
            }
            return true;
        } catch (Exception $e) {
            if ($this->logger) {
                $this->logger->error("Failed to fix directory permissions: " . $e->getMessage(), Logger::CATEGORY_PDF, []);
            }
            return false;
        }
    }
}
?>
