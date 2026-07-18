<?php
/**
 * Production Front Controller
 * ============================
 * This file should be the ONLY PHP file inside the public web root.
 *
 * Apache/Nginx document root: /path/to/RoyalPanel/public/
 * All PHP application code lives OUTSIDE the web root (../core/, ../int/, etc.)
 *
 * Usage:
 *   Apache:  DocumentRoot /var/www/RoyalPanel/public
 *   Nginx:   root /var/www/RoyalPanel/public;
 */

// Load the main application entry point from outside the web root
require __DIR__ . '/../index.php';
