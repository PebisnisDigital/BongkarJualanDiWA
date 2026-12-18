FROM php:8.4-apache
RUN docker-php-ext-install pdo_mysql \
 && a2enmod rewrite headers \
 && sed -i 's/^Listen 80$/Listen 8080/' /etc/apache2/ports.conf \
 && sed -i 's/\*:80>/*:8080>/' /etc/apache2/sites-available/000-default.conf
WORKDIR /var/www/html
COPY *.html *.png *.webp ./
COPY admin/ ./admin/
COPY api/ ./api/
COPY member/ ./member/
COPY Landingpage/ ./Landingpage/
COPY railway/apache.conf /etc/apache2/conf-enabled/bongkarwa.conf
COPY railway/schema.sql railway/migrate.php railway/start.sh /opt/bongkarwa/
RUN mkdir -p /opt/bongkarwa/material \
 && mv MateriUtama.html MATERIUPDATE.html bonus*.html /opt/bongkarwa/material/ \
 && chmod 755 /opt/bongkarwa/start.sh
EXPOSE 8080
CMD ["/opt/bongkarwa/start.sh"]
