<?php
/**
 * Mindee OCR Helper
 */
class MindeeHelper {
    private $apiKey;
    private $apiUrl = 'https://api.mindee.net/v1/products/mindee/invoices/v4/predict';

    public function __construct() {
        // Try multiple ways to get the key
        $this->apiKey = getenv('MINDEE_API_KEY');
        
        if (!$this->apiKey && isset($_ENV['MINDEE_API_KEY'])) {
            $this->apiKey = $_ENV['MINDEE_API_KEY'];
        }
        
        if (!$this->apiKey) {
            // Fallback to manual .env read if other methods fail
            $envFiles = [
                __DIR__ . '/../../.env',
                __DIR__ . '/../.env',
                '/home/runner/workspace/.env'
            ];
            
            foreach ($envFiles as $file) {
                if (file_exists($file)) {
                    $content = file_get_contents($file);
                    if (preg_match('/MINDEE_API_KEY\s*=\s*["\']?([^"\']+)["\']?/', $content, $matches)) {
                        $this->apiKey = trim($matches[1]);
                        break;
                    }
                }
            }
        }
        
        if ($this->apiKey) {
            error_log("MindeeHelper: API Key loaded successfully");
        } else {
            error_log("MindeeHelper: API Key NOT FOUND in any source");
        }
    }

    public function scanInvoice($filePath) {
        if (empty($this->apiKey)) {
            throw new Exception('Mindee API Key is missing. Please add it to Replit Secrets.');
        }

        if (!file_exists($filePath)) {
            throw new Exception('File not found for scanning: ' . $filePath);
        }

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $this->apiUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Token ' . $this->apiKey
        ]);

        $fileData = [
            'document' => new CURLFile($filePath)
        ];
        curl_setopt($ch, CURLOPT_POSTFIELDS, $fileData);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        
        if (curl_errno($ch)) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new Exception('OCR Service Connection Error: ' . $error);
        }
        curl_close($ch);

        $data = json_decode($response, true);

        if ($httpCode !== 201 && $httpCode !== 200) {
            $errorMsg = $data['api_request']['error']['message'] ?? 'Mindee API returned error ' . $httpCode;
            error_log("Mindee API Error: " . $response);
            throw new Exception('OCR Service Error: ' . $errorMsg);
        }

        if (!isset($data['document']['inference']['prediction'])) {
            error_log("Mindee Invalid Response: " . $response);
            throw new Exception('OCR Service returned invalid data structure');
        }

        return $this->parseResponse($data);
    }

    private function parseResponse($data) {
        $prediction = $data['document']['inference']['prediction'];
        
        // Extract fields with fallback to null
        return [
            'vendor_name' => $prediction['supplier_name']['value'] ?? null,
            'gstin' => $this->extractGSTIN($prediction),
            'invoice_no' => $prediction['invoice_number']['value'] ?? null,
            'date' => $prediction['date']['value'] ?? null,
            'total_amount' => $prediction['total_amount']['value'] ?? null,
            'confidence' => $prediction['supplier_name']['confidence'] ?? 0
        ];
    }

    private function extractGSTIN($prediction) {
        if (!empty($prediction['supplier_registration'])) {
            foreach ($prediction['supplier_registration'] as $reg) {
                // Return first registration value found
                if (!empty($reg['value'])) return $reg['value'];
            }
        }
        return null;
    }
}
