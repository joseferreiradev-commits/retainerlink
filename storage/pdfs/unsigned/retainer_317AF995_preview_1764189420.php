<?php
// Preview file - shows original PDF + signature confirmation
$originalPdfFilename = 'retainer_F34C83AC_1764189420.pdf';
$caseName = 'Ferreira';
$amount = '2,000.00';
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Retainer Agreement Preview</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: #f5f5f5; padding: 20px; }
        .container { max-width: 900px; margin: 0 auto; }
        
        /* Original Document Section */
        .document-section {
            background: white;
            border: 1px solid #ddd;
            border-radius: 8px;
            margin-bottom: 0;
            overflow: hidden;
        }
        
        .section-header {
            background: #0066cc;
            color: white;
            padding: 12px 16px;
            font-weight: bold;
            font-size: 14px;
        }
        
        .pdf-viewer {
            width: 100%;
            height: 600px;
            border: none;
            display: block;
        }
        
        /* Signature Section */
        .signature-section {
            background: white;
            border: 1px solid #ddd;
            border-top: none;
            border-radius: 0 0 8px 8px;
            padding: 30px;
            margin-bottom: 20px;
        }
        
        .signature-section h3 {
            color: #0066cc;
            margin-bottom: 15px;
            font-size: 16px;
        }
        
        .signature-section p {
            color: #333;
            line-height: 1.6;
            margin-bottom: 20px;
            font-size: 14px;
        }
        
        .signature-line {
            margin-top: 30px;
            padding-top: 20px;
            border-top: 2px solid #333;
            width: 300px;
            margin-left: 0;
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
    </style>
</head>
<body>
    <div class="container">
        <!-- Original Document -->
        <div class="document-section">
            <div class="section-header">📄 Your Retainer Agreement Document</div>
            <iframe src="/retainerlink/storage/pdfs/unsigned/<?php echo $originalPdfFilename; ?>" class="pdf-viewer"></iframe>
        </div>
        
        <!-- Signature Confirmation -->
        <div class="signature-section">
            <h3>✓ Agreement Confirmation & Signature</h3>
            
            <p>By signing below, you confirm that you have reviewed the retainer agreement document shown above and agree to all terms and conditions contained in that document.</p>
            
            <div class="case-details">
                <div><strong>Case Name:</strong> <span><?php echo htmlspecialchars($caseName); ?></span></div>
                <div><strong>Retainer Amount:</strong> <span>$<?php echo $amount; ?></span></div>
            </div>
            
            <p><strong>By signing electronically below, you authorize the charge as specified in the document above.</strong></p>
            
            <div class="signature-line">
                Signature: ___________________
            </div>
        </div>
    </div>
</body>
</html>