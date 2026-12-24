<img src=".github/logo.svg" width="72" height="72" alt="">

# template-php-app

Starting point for umpty PHP application projects.

## Install and update

Needs a web host with HTTPS and PHP 8.5 with the extensions `mbstring`, `pdo`, `pdo_sqlite` and `Zend OPcache`. Apache also needs `mod_rewrite` and `AllowOverride All`: a 403 or a list of files instead of the page means that one is missing. In a directory that the web server serves:

```sh
git clone --branch release https://github.com/umpty/template-php-app.git
```

Update:

```sh
git -C template-php-app pull
```

When an update was interrupted and the command now refuses:

```sh
find template-php-app/.git -name '*.lock' -delete
git -C template-php-app reset --hard origin/release
```

Without Git, one command does both:

```sh
mkdir -p template-php-app && curl -fsSLO https://github.com/umpty/template-php-app/releases/latest/download/template-php-app.tar.gz && tar -xzf template-php-app.tar.gz -C template-php-app --strip-components 1
```

The next visit finishes the update, from any version. Everything of yours is in `template-php-app/var/`, which no update touches. To back up, copy it.

## Usage

Open `https://<your site>/template-php-app/`. The page keeps notes. It has no accounts, so everyone who can open it can read and write.

From a shell, as the user PHP runs as:

```sh
php template-php-app/bin/template-php-app status
```

## Configuration

`template-php-app/var/config.ini`, created on the first visit:

| Setting | Default | Means |
|---|---|---|
| `title` | `template-php-app` | The name at the top of the page |
| `proxy` | empty | The address of a proxy in front of the site that ends HTTPS, as PHP sees it, like `127.0.0.1`. More than one: with spaces between. Only from there `X-Forwarded-Proto` is believed. The proxy has to pass on the `Host` it received |

On Apache and LiteSpeed the included `.htaccess` keeps everything but `public/` out of reach. OpenLiteSpeed reads it only when it starts: restart it after an update. On another server make `public/` the web root and send what is not a file to `index.php`. For nginx, with the address of your PHP:

```nginx
root /srv/template-php-app/public;
set $kept "";
if ($arg_v != "") {
    set $kept "public, max-age=31536000, immutable";
}
location / {
    add_header X-Content-Type-Options nosniff always;
    add_header Cache-Control $kept;
    try_files $uri /index.php$is_args$args;
}
location ~ (^|/)\.(?!well-known/)|\.php$ {
    return 404;
}
location = /index.php {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root/index.php;
    fastcgi_pass unix:/run/php/php-fpm.sock;
}
```

The web server sends the files in `public/` itself. They carry `X-Content-Type-Options: nosniff` on Apache with `mod_headers` and with these rules for nginx. On Apache without `mod_headers` and on OpenLiteSpeed they go out without it, until the header is added in the configuration of the server.

OPcache needs no setting. With `opcache.validate_timestamps=0` together with `opcache.restrict_api` an update works too, but pages stay slower until PHP is restarted.

## Development

```sh
make check
make serve
```

See [CONTRIBUTING.md](CONTRIBUTING.md).

## License

[MIT](LICENSE)
