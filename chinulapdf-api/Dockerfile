FROM php:8.2-cli

# Install system dependencies: Ghostscript for compress/PDF-to-image, Imagick for image ops
RUN apt-get update && apt-get install -y \
    ghostscript \
    libmagickwand-dev \
    imagemagick \
    libzip-dev \
    zip \
    unzip \
    git \
    curl \
    && rm -rf /var/lib/apt/lists/*

# Install PHP extensions
RUN pecl install imagick \
    && docker-php-ext-enable imagick \
    && docker-php-ext-install zip gd

# Allow ImageMagick to read/write PDFs (policy fix)
RUN sed -i 's/<policy domain="coder" rights="none" pattern="PDF" \/>/<policy domain="coder" rights="read|write" pattern="PDF" \/>/' /etc/ImageMagick-6/policy.xml || true

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /app

# Copy project files
COPY . .

# Install PHP dependencies
RUN composer install --optimize-autoloader --no-dev --no-interaction

# Create required directories with correct permissions
RUN mkdir -p tmp uploads frontend \
    && chmod 777 tmp uploads

# PHP config for large file uploads
RUN echo "upload_max_filesize = 50M" >> /usr/local/etc/php/php.ini \
    && echo "post_max_size = 55M" >> /usr/local/etc/php/php.ini \
    && echo "memory_limit = 256M" >> /usr/local/etc/php/php.ini \
    && echo "max_execution_time = 120" >> /usr/local/etc/php/php.ini

# Expose port (Render sets $PORT dynamically)
EXPOSE 10000

# Start PHP built-in server
CMD php -S 0.0.0.0:${PORT:-10000} -t public router.php
