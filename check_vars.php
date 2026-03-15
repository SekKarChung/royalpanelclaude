<?php
echo "max_input_vars: " . ini_get('max_input_vars');
echo "<br>";
echo "pdo_mysql: " . (extension_loaded('pdo_mysql') ? 'Loaded' : 'Not Loaded');
