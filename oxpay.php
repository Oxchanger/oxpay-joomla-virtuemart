<?php
/**
 * OxPay Crypto Payment Gateway plugin for Joomla 4/5 & VirtueMart 4.
 *
 * @package    VirtueMart
 * @subpackage Plugins - vmpayment
 * @author     OxWallet / OxLabs
 * @copyright  Copyright (C) 2026 OxWallet / OxLabs. All rights reserved.
 * @license    MIT License (https://opensource.org/licenses/MIT)
 */

defined('_JEXEC') or die('Restricted access');

if (!class_exists('vmPSPlugin')) {
    require_once JPATH_VM_PLUGINS . '/vmpsplugin.php';
}

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;

class plgVmPaymentOxpay extends vmPSPlugin
{
    private const PLUGIN_VERSION = '1.0.0';

    /**
     * @param object $subject
     * @param array  $config
     */
    public function __construct(&$subject, $config)
    {
        parent::__construct($subject, $config);

        $this->_loggable   = true;
        $this->tableFields = array_keys($this->getTableSQLFields());
        $this->_tablepkey  = 'id';
        $this->_tableId    = 'id';

        $varsToPush = [
            'api_url'           => ['https://oxwallet.app', 'char'],
            'api_key'           => ['', 'char'],
            'webhook_secret'    => ['', 'char'],
            'custody_mode'      => ['', 'char'],
            'replay_protection' => [1, 'int'],
            'status_pending'    => ['P', 'char'],
            'status_success'    => ['C', 'char'],
            'status_partial'    => ['U', 'char'],
            'status_canceled'   => ['X', 'char'],
            'countries'         => ['', 'char'],
            'min_amount'        => ['', 'float'],
            'max_amount'        => ['', 'float'],
        ];

        $this->setConfigParameterable($this->_configTableFieldName, $varsToPush);
    }

    /**
     * Create plugin database table SQL.
     *
     * @return string
     */
    public function getVmPluginCreateTableSQL()
    {
        return $this->createTableSQL('Payment OxPay Table');
    }

    /**
     * Define columns for #__virtuemart_payment_plg_oxpay.
     *
     * @return array
     */
    public function getTableSQLFields()
    {
        return [
            'id'                          => 'int(11) UNSIGNED NOT NULL AUTO_INCREMENT',
            'virtuemart_order_id'         => 'int(11) UNSIGNED',
            'order_number'                => 'char(64)',
            'virtuemart_paymentmethod_id' => 'mediumint(1) UNSIGNED',
            'payment_name'                => 'varchar(500)',
            'payment_order_total'         => 'decimal(15,5) NOT NULL DEFAULT \'0.00000\'',
            'payment_currency'            => 'char(3)',
            'oxpay_invoice_code'          => 'varchar(128)',
            'oxpay_status'                => 'varchar(32)',
            'oxpay_tx_hash'               => 'varchar(255)',
            'oxpay_raw_response'          => 'text',
        ];
    }

    /**
     * Create OxPay invoice when the shopper confirms the VirtueMart order.
     *
     * @param VirtueMartCart $cart
     * @param array          $order
     * @return bool|null
     */
    public function plgVmConfirmedOrder($cart, $order)
    {
        if (!($method = $this->getVmPluginMethod($order['details']['BT']->virtuemart_paymentmethod_id))) {
            return null;
        }

        if (!$this->selectedThisElement($method->payment_element)) {
            return false;
        }

        $bt      = $order['details']['BT'];
        $orderId = (int) $bt->virtuemart_order_id;
        $orderNo = (string) $bt->order_number;
        $pmId    = (int) $bt->virtuemart_paymentmethod_id;

        $currencyCode = 'USD';
        if (!empty($bt->order_currency)) {
            $currencyModel = VmModel::getModel('currency');
            $currencyObj   = $currencyModel->getCurrency((int) $bt->order_currency);
            if ($currencyObj && !empty($currencyObj->currency_code_3)) {
                $currencyCode = strtoupper((string) $currencyObj->currency_code_3);
            }
        }

        $amount      = number_format((float) $bt->order_total, 2, '.', '');
        $apiUrl      = rtrim(trim((string) $method->api_url) ?: 'https://oxwallet.app', '/');
        $apiKey      = trim((string) $method->api_key);
        $custodyMode = trim((string) $method->custody_mode);
        if (!in_array($custodyMode, ['', 'non_custodial', 'custodial'], true)) {
            $custodyMode = '';
        }

        if ('' === $apiKey) {
            Factory::getApplication()->enqueueMessage(Text::_('VMPAYMENT_OXPAY_ERR_MISSING_KEY'), 'error');
            return false;
        }

        $baseUrl    = rtrim(Uri::root(), '/') . '/';
        $returnUrl  = $baseUrl . 'index.php?option=com_virtuemart&view=pluginresponse&task=pluginresponsereceived&pm=' . $pmId . '&on=' . rawurlencode($orderNo);
        $cancelUrl  = $baseUrl . 'index.php?option=com_virtuemart&view=pluginresponse&task=pluginUserPaymentCancel&pm=' . $pmId . '&on=' . rawurlencode($orderNo);
        $webhookUrl = $baseUrl . 'index.php?option=com_virtuemart&view=pluginresponse&task=pluginnotification&tmpl=component&pm=' . $pmId;

        $shopName     = Factory::getApplication()->get('sitename', 'Store');
        $customerName = trim((string) $bt->first_name . ' ' . (string) $bt->last_name);

        $payload = [
            'amount'      => $amount,
            'currency'    => $currencyCode,
            'orderId'     => $orderNo,
            'title'       => $shopName . ' Order #' . $orderNo,
            'custodyMode' => $custodyMode,
            'returnUrl'   => $returnUrl,
            'cancelUrl'   => $cancelUrl,
            'webhookUrl'  => $webhookUrl,
            'customer'    => [
                'email' => (string) $bt->email,
                'name'  => $customerName,
            ],
            'metadata'    => [
                'platform'      => 'joomla-virtuemart',
                'pluginVersion' => self::PLUGIN_VERSION,
            ],
        ];

        $response = $this->oxpayApiRequest($apiUrl, $apiKey, 'POST', '/v1/pay/invoices', $payload);
        if (!$response['ok'] || empty($response['data']['invoice']['checkoutUrl'])) {
            $errMsg = !empty($response['error']) ? $response['error'] : Text::_('VMPAYMENT_OXPAY_ERR_CREATE_INVOICE');
            Factory::getApplication()->enqueueMessage('OxPay: ' . $errMsg, 'error');
            return false;
        }

        $inv         = $response['data']['invoice'];
        $invoiceCode = isset($inv['invoiceCode']) ? (string) $inv['invoiceCode'] : '';
        $checkoutUrl = (string) $inv['checkoutUrl'];

        $dbValues = [
            'virtuemart_order_id'         => $orderId,
            'order_number'                => $orderNo,
            'virtuemart_paymentmethod_id' => $pmId,
            'payment_name'                => $this->renderPluginName($method),
            'payment_order_total'         => (float) $bt->order_total,
            'payment_currency'            => $currencyCode,
            'oxpay_invoice_code'          => $invoiceCode,
            'oxpay_status'                => 'PENDING',
            'oxpay_tx_hash'               => '',
            'oxpay_raw_response'          => json_encode($inv),
        ];
        $this->storePSPluginInternalData($dbValues);

        $orderModel = VmModel::getModel('orders');
        $pending    = !empty($method->status_pending) ? (string) $method->status_pending : 'P';
        $orderModel->updateStatusForOneOrder(
            $orderId,
            [
                'order_status'      => $pending,
                'customer_notified' => 0,
                'comments'          => sprintf('Awaiting OxPay crypto payment (%s).', $invoiceCode),
            ],
            true
        );

        $app = Factory::getApplication();
        $app->redirect($checkoutUrl);
        return true;
    }

    /**
     * Handle incoming HMAC-SHA256 signed OxPay webhooks.
     *
     * @return bool|null
     */
    public function plgVmOnPaymentNotification()
    {
        $app  = Factory::getApplication();
        $pmId = $app->input->getInt('pm', 0);

        if ($pmId <= 0 || !($method = $this->getVmPluginMethod($pmId))) {
            return null;
        }

        if (!$this->selectedThisElement($method->payment_element)) {
            return null;
        }

        $rawBody   = file_get_contents('php://input');
        $rawBody   = is_string($rawBody) ? $rawBody : '';
        $hdrEvent  = isset($_SERVER['HTTP_X_OXPAY_EVENT']) ? trim((string) $_SERVER['HTTP_X_OXPAY_EVENT']) : '';
        $timestamp = isset($_SERVER['HTTP_X_OXPAY_TIMESTAMP']) ? trim((string) $_SERVER['HTTP_X_OXPAY_TIMESTAMP']) : '';
        $signature = isset($_SERVER['HTTP_X_OXPAY_SIGNATURE']) ? trim((string) $_SERVER['HTTP_X_OXPAY_SIGNATURE']) : '';

        $secret      = trim((string) $method->webhook_secret);
        $checkReplay = !isset($method->replay_protection) || (int) $method->replay_protection === 1;

        if ($checkReplay && '' !== $timestamp) {
            if (!ctype_digit($timestamp)) {
                $this->sendJsonResponse(401, ['error' => 'Invalid webhook timestamp']);
            }
            $tsInt = (int) $timestamp;
            if ($tsInt > 9999999999) {
                $tsInt = (int) floor($tsInt / 1000);
            }
            if (abs(time() - $tsInt) > 300) {
                $this->sendJsonResponse(401, ['error' => 'Webhook timestamp expired']);
            }
        }

        if ('' !== $secret) {
            if ('' === $signature || '' === $timestamp) {
                $this->sendJsonResponse(401, ['error' => 'Missing HMAC signature or timestamp']);
            }
            $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);
            if (!hash_equals($expected, $signature)) {
                $this->sendJsonResponse(401, ['error' => 'Invalid HMAC signature']);
            }
        }

        $data = json_decode($rawBody, true);
        if (!is_array($data)) {
            $this->sendJsonResponse(400, ['error' => 'Invalid JSON payload']);
        }

        $event = !empty($data['event']) ? (string) $data['event'] : $hdrEvent;
        if ('webhook.test' === $event) {
            $this->sendJsonResponse(200, [
                'ok'      => true,
                'message' => 'OxPay Joomla VirtueMart webhook verified',
            ]);
        }

        $inv         = isset($data['invoice']) && is_array($data['invoice']) ? $data['invoice'] : [];
        $rawOrderRef = isset($inv['externalOrderId']) ? (string) $inv['externalOrderId'] : (isset($inv['orderId']) ? (string) $inv['orderId'] : '');

        $orderModel = VmModel::getModel('orders');
        $orderId    = 0;

        if ('' !== $rawOrderRef) {
            $orderId = (int) $orderModel->getOrderIdByOrderNumber($rawOrderRef);
            if ($orderId <= 0 && ctype_digit($rawOrderRef)) {
                $orderId = (int) $rawOrderRef;
            }
        }

        if ($orderId <= 0) {
            $this->sendJsonResponse(404, ['error' => 'Order not found']);
        }

        $orderObj = $orderModel->getOrder($orderId);
        if (empty($orderObj['details']['BT'])) {
            $this->sendJsonResponse(404, ['error' => 'Order details not found']);
        }

        $currentStatus = (string) $orderObj['details']['BT']->order_status;
        $status        = isset($inv['status']) ? strtoupper((string) $inv['status']) : '';
        $txHash        = isset($inv['txHash']) ? (string) $inv['txHash'] : '';
        $symbol        = isset($inv['symbol']) ? (string) $inv['symbol'] : '';
        $received      = isset($inv['receivedCrypto']) ? (string) $inv['receivedCrypto'] : '';
        $invoiceCode   = isset($inv['invoiceCode']) ? (string) $inv['invoiceCode'] : '';

        $statusPending  = !empty($method->status_pending) ? (string) $method->status_pending : 'P';
        $statusSuccess  = !empty($method->status_success) ? (string) $method->status_success : 'C';
        $statusPartial  = !empty($method->status_partial) ? (string) $method->status_partial : 'U';
        $statusCanceled = !empty($method->status_canceled) ? (string) $method->status_canceled : 'X';

        $this->storePSPluginInternalData([
            'virtuemart_order_id'         => $orderId,
            'order_number'                => (string) $orderObj['details']['BT']->order_number,
            'virtuemart_paymentmethod_id' => $pmId,
            'payment_name'                => $this->renderPluginName($method),
            'payment_order_total'         => (float) $orderObj['details']['BT']->order_total,
            'payment_currency'            => isset($inv['currency']) ? strtoupper((string) $inv['currency']) : 'USD',
            'oxpay_invoice_code'          => $invoiceCode,
            'oxpay_status'                => $status,
            'oxpay_tx_hash'               => $txHash,
            'oxpay_raw_response'          => $rawBody,
        ]);

        if ('PAID' === $status || 'OVERPAID' === $status) {
            if ($currentStatus !== $statusSuccess) {
                $orderModel->updateStatusForOneOrder(
                    $orderId,
                    [
                        'order_status'      => $statusSuccess,
                        'customer_notified' => 1,
                        'comments'          => sprintf('OxPay confirmed %s %s (%s). Tx: %s', $received, $symbol, $status, $txHash),
                    ],
                    true
                );
            }
        } elseif ('PARTIALLY_PAID' === $status) {
            $orderModel->updateStatusForOneOrder(
                $orderId,
                [
                    'order_status'      => $statusPartial,
                    'customer_notified' => 0,
                    'comments'          => sprintf('OxPay partial payment received (%s %s). Tx: %s', $received, $symbol, $txHash),
                ],
                true
            );
        } elseif ('EXPIRED' === $status || 'FAILED' === $status) {
            if ($currentStatus === $statusPending) {
                $orderModel->updateStatusForOneOrder(
                    $orderId,
                    [
                        'order_status'      => $statusCanceled,
                        'customer_notified' => 0,
                        'comments'          => sprintf('OxPay crypto invoice %s.', strtolower($status)),
                    ],
                    true
                );
            }
        }

        $this->sendJsonResponse(200, ['ok' => true]);
        return true;
    }

    /**
     * Handle shopper redirect return from OxPay hosted checkout.
     *
     * @param string $html
     * @return bool|null
     */
    public function plgVmOnPaymentResponseReceived(&$html)
    {
        $app  = Factory::getApplication();
        $pmId = $app->input->getInt('pm', 0);

        if ($pmId <= 0 || !($method = $this->getVmPluginMethod($pmId))) {
            return null;
        }

        if (!$this->selectedThisElement($method->payment_element)) {
            return false;
        }

        $orderNumber = $app->input->getString('on', '');
        $orderModel  = VmModel::getModel('orders');
        $orderId     = $orderNumber !== '' ? (int) $orderModel->getOrderIdByOrderNumber($orderNumber) : 0;

        if ($orderId > 0) {
            $paymentRow = $this->getDataByOrderId($orderId);
            if ($paymentRow && !empty($paymentRow->oxpay_invoice_code)) {
                $apiUrl = rtrim(trim((string) $method->api_url) ?: 'https://oxwallet.app', '/');
                $apiKey = trim((string) $method->api_key);
                if ('' !== $apiKey) {
                    $this->oxpayApiRequest($apiUrl, $apiKey, 'GET', '/v1/pay/invoices/' . rawurlencode($paymentRow->oxpay_invoice_code));
                }
            }
        }

        if (!class_exists('VirtueMartCart')) {
            require_once JPATH_VM_SITE . '/helpers/cart.php';
        }
        $cart = VirtueMartCart::getCart();
        $cart->emptyCart();

        $html = '<div class="oxpay-vm-return">'
            . '<h3>' . htmlspecialchars(Text::_('VMPAYMENT_OXPAY_RETURN_TITLE'), ENT_QUOTES, 'UTF-8') . '</h3>'
            . '<p>' . htmlspecialchars(Text::_('VMPAYMENT_OXPAY_RETURN_DESC'), ENT_QUOTES, 'UTF-8') . '</p>'
            . ($orderNumber !== '' ? '<p><strong>Order:</strong> ' . htmlspecialchars($orderNumber, ENT_QUOTES, 'UTF-8') . '</p>' : '')
            . '</div>';

        return true;
    }

    /**
     * Handle shopper cancel redirect from OxPay hosted checkout.
     *
     * @return bool|null
     */
    public function plgVmOnUserPaymentCancel()
    {
        $app  = Factory::getApplication();
        $pmId = $app->input->getInt('pm', 0);

        if ($pmId <= 0 || !($method = $this->getVmPluginMethod($pmId))) {
            return null;
        }

        if (!$this->selectedThisElement($method->payment_element)) {
            return false;
        }

        $orderNumber = $app->input->getString('on', '');
        if ($orderNumber !== '') {
            $orderModel = VmModel::getModel('orders');
            $orderId    = (int) $orderModel->getOrderIdByOrderNumber($orderNumber);
            if ($orderId > 0) {
                $this->handlePaymentUserCancel($orderId);
            }
        }

        $app->enqueueMessage(Text::_('VMPAYMENT_OXPAY_PAYMENT_CANCELED'), 'warning');
        return true;
    }

    /**
     * Validate order total and country conditions.
     *
     * @param VirtueMartCart $cart
     * @param object         $method
     * @param array          $cart_prices
     * @return bool
     */
    protected function checkConditions($cart, $method, $cart_prices)
    {
        $amount    = (float) $cart_prices['salesPrice'];
        $minAmount = isset($method->min_amount) && $method->min_amount !== '' ? (float) $method->min_amount : 0.0;
        $maxAmount = isset($method->max_amount) && $method->max_amount !== '' ? (float) $method->max_amount : 0.0;

        if ($minAmount > 0 && $amount < $minAmount) {
            return false;
        }
        if ($maxAmount > 0 && $amount > $maxAmount) {
            return false;
        }

        $countries = [];
        if (!empty($method->countries)) {
            $countries = is_array($method->countries) ? $method->countries : [(int) $method->countries];
        }

        if (!empty($countries)) {
            $address   = $cart->getST();
            $countryId = isset($address['virtuemart_country_id']) ? (int) $address['virtuemart_country_id'] : 0;
            if ($countryId > 0 && !in_array($countryId, $countries, false)) {
                return false;
            }
        }

        return true;
    }

    public function plgVmOnStoreInstallPaymentPluginTable($jplugin_id)
    {
        return $this->onStoreInstallPluginTable($jplugin_id);
    }

    public function plgVmOnSelectCheckPayment(VirtueMartCart $cart, &$msg)
    {
        return $this->OnSelectCheck($cart);
    }

    public function plgVmDisplayListFEPayment(VirtueMartCart $cart, $selected = 0, &$htmlIn)
    {
        return $this->displayListFE($cart, $selected, $htmlIn);
    }

    public function plgVmonSelectedCalculatePricePayment(VirtueMartCart $cart, array &$cart_prices, &$cart_prices_name)
    {
        return $this->onSelectedCalculatePrice($cart, $cart_prices, $cart_prices_name);
    }

    public function plgVmOnCheckAutomaticSelectedPayment(VirtueMartCart $cart, array $cart_prices = [], &$paymentCounter = 0)
    {
        return $this->onCheckAutomaticSelected($cart, $cart_prices, $paymentCounter);
    }

    public function plgVmOnShowOrderFEPayment($virtuemart_order_id, $virtuemart_paymentmethod_id, &$payment_name)
    {
        $this->onShowOrderFE($virtuemart_order_id, $virtuemart_paymentmethod_id, $payment_name);
    }

    public function plgVmonShowOrderPrintPayment($order_number, $method_id)
    {
        return $this->onShowOrderPrint($order_number, $method_id);
    }

    public function plgVmDeclarePluginParamsPaymentVM3(&$data)
    {
        return $this->declarePluginParams('payment', $data);
    }

    public function plgVmSetOnTablePluginParamsPayment($name, $id, &$table)
    {
        return $this->setOnTablePluginParams($name, $id, $table);
    }

    /**
     * Perform an HTTP request against the OxPay REST API.
     *
     * @param string     $apiUrl
     * @param string     $apiKey
     * @param string     $method
     * @param string     $path
     * @param array|null $body
     * @return array
     */
    protected function oxpayApiRequest($apiUrl, $apiKey, $method, $path, array $body = null)
    {
        $ch = curl_init($apiUrl . $path);
        if (false === $ch) {
            return ['ok' => false, 'error' => 'Unable to initialize cURL.'];
        }

        $headers = [
            'Accept: application/json',
            'X-OxPay-Key: ' . $apiKey,
        ];

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];

        if (null !== $body) {
            $headers[]                   = 'Content-Type: application/json';
            $options[CURLOPT_POSTFIELDS] = json_encode($body);
        }

        $options[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $options);

        $rawResponse = curl_exec($ch);
        $curlError   = curl_error($ch);
        $httpCode    = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (false === $rawResponse) {
            return ['ok' => false, 'error' => 'Connection error: ' . $curlError];
        }

        $decoded = json_decode($rawResponse, true);
        if ($httpCode < 200 || $httpCode >= 300 || !is_array($decoded)) {
            $err = (is_array($decoded) && !empty($decoded['error'])) ? (string) $decoded['error'] : ('HTTP ' . $httpCode);
            return ['ok' => false, 'error' => $err];
        }

        return ['ok' => true, 'data' => $decoded];
    }

    /**
     * Output JSON response with HTTP status code and halt execution.
     *
     * @param int   $statusCode
     * @param array $payload
     */
    protected function sendJsonResponse($statusCode, array $payload)
    {
        http_response_code((int) $statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload);
        exit;
    }
}
