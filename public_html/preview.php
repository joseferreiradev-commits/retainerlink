<?php
/**
 * Dynamic Preview Handler
 * Displays uploaded PDF + signature confirmation
 */

// Get data from URL parameters
$pdfFile = $_GET['pdf'] ?? '';
$caseName = $_GET['case_name'] ?? 'Retainer Agreement';
$amount = $_GET['amount'] ?? '0.00';

if (empty($pdfFile)) {
    die('No PDF file specified');
}

// Ensure the PDF file exists
if (!file_exists($_SERVER['DOCUMENT_ROOT'] . $pdfFile)) {
    die('PDF file not found');
}

// Get the full file path
$fullPath = $_SERVER['DOCUMENT_ROOT'] . $pdfFile;

// Read and serve the PDF
$pdfContent = file_get_contents($fullPath);

?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Retainer Agreement Preview</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: white; }
        
        .document-section {
            width: 100%;
            min-height: 800px;
            border-bottom: 3px dashed #ccc;
            padding-bottom: 20px;
        }
        
        .signature-section {
            padding: 40px 30px;
            background: white;
        }
        
        .signature-section h3 {
            color: #0066cc;
            margin-bottom: 15px;
            font-size: 18px;
        }
        
        .signature-section p {
            color: #333;
            line-height: 1.6;
            margin-bottom: 15px;
            font-size: 14px;
        }
        
        .signature-line {
            margin-top: 30px;
            padding-top: 20px;
            border-top: 2px solid #333;
            width: 300px;
        }
        
        .case-details {
            background: #f9f9f9;
            padding: 15px;
            border-radius: 4px;
            margin: 15px 0;
            font-size: 14px;
        }
        
        .case-details div {
            display: flex;
            justify-content: space-between;
            margin: 8px 0;
        }
        
        .case-details strong {
            color: #0066cc;
        }

        /* PDF Embedded */
        .pdf-embed {
            width: 100%;
            height: auto;
        }
    </style>
</head>
<body>
    <!-- Original Document -->
    <div class="document-section">
        <embed src="<?php echo htmlspecialchars($pdfFile); ?>" type="application/pdf" width="100%" height="800" />
    </div>
    
    <!-- Signature Confirmation -->
    <div class="signature-section">
        <h3>✓ Agreement Confirmation & Signature</h3>
        
        <p>By signing below, you confirm that you have reviewed the retainer agreement document shown above and agree to all terms and conditions contained in that document.</p>
        
        <div class="case-details">
            <div><strong>Case Name:</strong> <span><?php echo htmlspecialchars($caseName); ?></span></div>
            <div><strong>Retainer Amount:</strong> <span>$<?php echo htmlspecialchars($amount); ?></span></div>
        </div>
        
        <p><strong>By signing electronically below, you authorize the charge as specified in the document above.</strong></p>
        
        <div class="signature-line">
            Signature: ___________________
        </div>
    </div>
</body>
</html>
