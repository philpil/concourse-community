<?php
declare(strict_types=1);
namespace Concourse;

use Concourse\Support\HttpError;
use Concourse\Support\Input;

final class Installer
{
    public static function requirements(): array
    {
        return [
            ['name'=>'Patched PHP 8.3.36+, 8.4.27+ or 8.5.12+','ok'=>\Concourse\Support\Runtime::supported(),'value'=>PHP_VERSION],
            ['name'=>'PDO database access','ok'=>extension_loaded('pdo'),'value'=>class_exists(\PDO::class)?implode(', ', \PDO::getAvailableDrivers()):'PDO is not enabled'],
            ['name'=>'Multibyte text','ok'=>extension_loaded('mbstring'),'value'=>'mbstring'],
            ['name'=>'File type detection','ok'=>extension_loaded('fileinfo'),'value'=>'fileinfo'],
            ['name'=>'Secret encryption','ok'=>extension_loaded('openssl'),'value'=>'OpenSSL'],
            ['name'=>'Private configuration directory','ok'=>is_writable(ROOT.'/config'),'value'=>'config/'],
            ['name'=>'Private storage directory','ok'=>is_writable(ROOT.'/storage'),'value'=>'storage/'],
        ];
    }
    public static function token(): string
    {
        $environment = getenv('INSTALL_TOKEN');
        if ($environment) return $environment;
        $path = ROOT . '/config/install.key';
        if (!is_file($path)) {
            $handle = @fopen($path, 'x');
            if ($handle) { fwrite($handle, Input::token()); fclose($handle); chmod($path, 0600); }
        }
        return is_file($path) ? trim((string)file_get_contents($path)) : '';
    }
    public static function authorize(array $input): void
    {
        $expected = self::token();
        HttpError::check(strlen($expected)>=24 && is_string($input['install_token']??null) && hash_equals($expected,$input['install_token']),403,'Enter the private installation key from config/install.key or INSTALL_TOKEN.');
    }
    public static function databaseConfig(array $data): array
    {
        $driver=Input::choice($data['driver']??'mysql',['mysql','sqlite'],'database type');
        $prefix=Input::text($data['prefix']??'cc_','Table prefix',20);
        HttpError::check(preg_match('/^[a-z][a-z0-9_]*$/D',$prefix)===1,400,'Use a lowercase letter followed by letters, digits or underscores for the table prefix.');
        if($driver==='sqlite') return ['driver'=>'sqlite','prefix'=>$prefix,'path'=>getenv('CONCOURSE_SQLITE_PATH')?:ROOT.'/storage/community.sqlite'];
        return ['driver'=>'mysql','prefix'=>$prefix,'host'=>Input::text($data['host']??'127.0.0.1','Database host',200),'port'=>Input::id($data['port']??3306,'Port',1,65535),'name'=>Input::text($data['database']??'','Database name',64),'username'=>Input::text($data['db_username']??'','Database username',100),'password'=>Input::text($data['db_password']??'','Database password',1000,0)];
    }
    public static function test(array $input): array
    {
        self::authorize($input);
        try { $db=new Database(self::databaseConfig($input)); $db->scalar('SELECT 1'); return ['ok'=>true,'message'=>'Connection successful. The installer can create the forum tables.']; }
        catch(\PDOException $error) { error_log('Database connection test failed: '.$error->getCode()); throw new HttpError(400,'Database connection failed. Check host, port, database name, credentials and the required PDO driver.'); }
    }
    public static function install(array $input): array
    {
        self::authorize($input);
        foreach(self::requirements() as $check) HttpError::check($check['ok'],400,'Server requirement not met: '.$check['name']);
        $configPath=getenv('CONCOURSE_CONFIG')?:ROOT.'/config/local.php';
        $lock=fopen(ROOT.'/storage/install.lock','c');
        HttpError::check($lock!==false && flock($lock,LOCK_EX|LOCK_NB),409,'Another installation is running.');
        try {
            HttpError::check(!is_file($configPath),409,'This installation is already configured.');
            $name=Input::text($input['name']??null,'Forum name',80);
            $url=rtrim(Input::safeUrl($input['base_url']??null),'/');
            $parts=parse_url($url);
            HttpError::check(!isset($parts['query']) && !isset($parts['fragment']) && !isset($parts['user']) && !isset($parts['pass']),400,'The forum URL cannot include query strings, fragments or credentials.');
            $username=Input::username($input['username']??null);$email=Input::email($input['email']??null);
            $hash=password_hash(Input::password($input['password']??null),PASSWORD_DEFAULT);
            $database=self::databaseConfig($input);
            try { $db=new Database($database); }
            catch(\PDOException $error) { throw new HttpError(400,'Cannot connect to the database. Create the database in your hosting panel and check its credentials.'); }
            foreach(array_keys(Schema::tables()) as $table) {
                $exists=$db->driver==='mysql'
                    ? $db->scalar('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?',[$db->prefix.$table])
                    : $db->scalar("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name=?",[$db->prefix.$table]);
                HttpError::check(!(int)$exists,409,'Tables already exist with this prefix. Select a different prefix or an empty database; existing data will not be overwritten.');
            }
            Schema::install($db);
            $id=$db->transaction(function()use($db,$username,$email,$hash,$name,$input):int{
                $id=$db->insert('users',['username'=>$username,'email'=>$email,'password_hash'=>$hash,'role'=>'admin','is_owner'=>1,'verified'=>1]);
                foreach([1=>'Guests',2=>'Members',3=>'Moderators',4=>'Administrators'] as $group=>$label)$db->insert('groups',['id'=>$group,'name'=>$label]);
                foreach(['name'=>$name,'tagline'=>'A place for good conversations.','accent'=>'#137f8d','registration'=>'true','require_verification'=>'false','reaction_types'=>'["like","thanks","insightful","celebrate"]','schema_version'=>(string)Schema::VERSION] as $key=>$value)$db->insert('settings',['setting_key'=>$key,'value'=>$value]);
                Seed::run($db,$id,($input['samples']??false)===true);
                return $id;
            });
            $config=['version'=>2,'base_url'=>$url,'app_key'=>Input::token(),'database'=>$database,'installed_at'=>Input::now()];
            $temporary=$configPath.'.'.bin2hex(random_bytes(6)).'.tmp';
            HttpError::check(file_put_contents($temporary,"<?php\ndeclare(strict_types=1);\nreturn ".var_export($config,true).";\n",LOCK_EX)!==false,500,'Unable to write the private configuration file.');
            chmod($temporary,0600);
            HttpError::check(rename($temporary,$configPath),500,'Unable to finalize configuration.');
            return ['ok'=>true,'user_id'=>$id,'base_url'=>$url,'name'=>$name];
        }finally{flock($lock,LOCK_UN);fclose($lock);}
    }
}
