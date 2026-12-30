FROM php:8.2-apache

# Enable Apache modules needed by .htaccess
RUN a2enmod rewrite headers

# Allow .htaccess overrides in /var/www/html
RUN sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf

# Copy application files into Apache document root
COPY simple_invoice/ /var/www/html/

# Ensure uploads directory is writable
RUN mkdir -p /var/www/html/uploads && chown -R www-data:www-data /var/www/html/uploads

# Configure Apache to listen on Render's $PORT (default 10000)
CMD ["sh", "-c", "PORT=${PORT:-10000}; sed -i \"s/Listen 80/Listen ${PORT}/\" /etc/apache2/ports.conf; sed -i \"s/:80/:${PORT}/\" /etc/apache2/sites-available/000-default.conf; apache2-foreground"]
