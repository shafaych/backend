# GHS CRM (Step 1 - Company Info)
Is `crm/` folder ko plugin `ghs-buyer-hunter/` ke andar rakhein, phir plugin ki main PHP file mein
sab se neeche sirf yeh ek line add karein:

    require_once plugin_dir_path( __FILE__ ) . 'crm/crm-loader.php';
