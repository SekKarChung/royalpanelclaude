<?php
/** Insert a new-install row using schema defaults and neutral required values. */
function installationInsert(PDO $db, string $table, array $values): int
{
    if (!in_array($table, ['currency','settings','themes','languages','clients'], true)) throw new InvalidArgumentException('Invalid installation table.');
    foreach ($db->query('SHOW COLUMNS FROM `'.$table.'`')->fetchAll(PDO::FETCH_ASSOC) as $column) {
        $field=$column['Field']; $type=$column['Type'];
        if (array_key_exists($field,$values) || str_contains($column['Extra'],'auto_increment') || $column['Null']==='YES' || $column['Default']!==null) continue;
        if (str_starts_with($type,'enum(')) { preg_match("/enum\('([^']*)'/",$type,$match); $values[$field]=$match[1]; }
        elseif (preg_match('/date|time/',$type)) $values[$field]=date('Y-m-d H:i:s');
        elseif (preg_match('/int|double|float|decimal/',$type)) $values[$field]=0;
        else $values[$field]='';
    }
    $keys=array_keys($values);
    $stmt=$db->prepare('INSERT INTO `'.$table.'` (`'.implode('`,`',$keys).'`) VALUES ('.implode(',',array_fill(0,count($keys),'?')).')');
    $stmt->execute(array_values($values)); return (int)$db->lastInsertId();
}
function installationBootstrap(PDO $db, string $email, string $username, string $password, string $currency): void
{
    if (!filter_var($email,FILTER_VALIDATE_EMAIL) || !preg_match('/^[a-zA-Z0-9_-]{3,64}$/',$username) || strlen($password)<12 || !preg_match('/^[A-Z]{3}$/',$currency)) throw new InvalidArgumentException('Valid admin email, username, 12+ character password and ISO currency are required.');
    $lock=$db->query("SELECT GET_LOCK('royalpanel_install',10)")->fetchColumn();
    if ((int)$lock!==1) throw new RuntimeException('Installation lock unavailable.');
    try {
        if ((int)$db->query('SELECT COUNT(*) FROM settings')->fetchColumn() || (int)$db->query('SELECT COUNT(*) FROM clients')->fetchColumn()) throw new RuntimeException('Installation requires empty settings and clients; existing panels must use migrations.');
        $db->beginTransaction();
        $id=installationInsert($db,'currency',['name'=>$currency,'value'=>1,'inverse_value'=>1,'symbol'=>$currency,'default'=>'1','rate'=>1]);
        installationInsert($db,'settings',['id'=>1,'site_theme'=>'Perfect','site_currency'=>$id,'site_name'=>'RoyalPanel','site_title'=>'RoyalPanel','site_language'=>'en','admin_mail'=>$email,'site_maintenance'=>'2','otp'=>1,'register_page'=>'1','panel_selling'=>1,'free_balance'=>1,'cache'=>1,'guard_system_status'=>1,'secret_key'=>bin2hex(random_bytes(32))]);
        require_once __DIR__ . '/core_module_definitions.php';
        $initialSettings=$db->query('SELECT referral,panel_selling,free_balance,ticket_system,guard_system_status,cache FROM settings WHERE id=1')->fetch(PDO::FETCH_ASSOC);
        if (!$initialSettings) throw new RuntimeException('Initial panel settings are unavailable.');
        $moduleInsert=$db->prepare('INSERT INTO modules (id,name,description,ajax_name,status,mod_sec) VALUES (:id,:name,:description,:ajax,:status,1)');
        foreach (coreModuleDefinitions() as $moduleId => [$name,$description,$ajax,$column]) {
            $status=(int)$initialSettings[$column];
            if (!in_array($status,[1,2],true)) throw new RuntimeException('Invalid initial module status.');
            $moduleInsert->execute(['id'=>$moduleId,'name'=>$name,'description'=>$description,'ajax'=>$ajax,'status'=>$status]);
        }
        installationInsert($db,'themes',['theme_name'=>'Perfect','theme_dirname'=>'Perfect','theme_extras'=>'{}']);
        installationInsert($db,'languages',['language_name'=>'English','language_code'=>'en']);
        $permissions=[];
        foreach (['admin_access','admins','alert_settings','bank_accounts','blog','broadcasts','child_panels','currency_settings','dripfeed','fake_order_settings','general_settings','guard_logs','kuponlar','language','logs','menu','modules','orders','pages','payments','payments_bonus','payments_settings','provider_logs','providers','refill','reports','services','subject','subscriptions','tasks','themes','tickets','users'] as $permission) $permissions[$permission]=1;
        installationInsert($db,'clients',['username'=>$username,'email'=>$email,'password'=>password_hash($password,PASSWORD_BCRYPT),'access'=>json_encode($permissions),'lang'=>'en','apikey'=>bin2hex(random_bytes(32)),'referral_code'=>bin2hex(random_bytes(8))]);
        require_once __DIR__ . '/menu_registry.php';
        royalpanel_menu_seed_system_rows($db);
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    finally { $db->query("SELECT RELEASE_LOCK('royalpanel_install')"); }
}
