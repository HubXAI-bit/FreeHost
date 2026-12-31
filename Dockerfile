FROM php:7.0-zts
RUN echo 'deb http://archive.debian.org/debian stretch main' > /etc/apt/sources.list \
 && apt-get -o Acquire::Check-Valid-Until=false update \
 && apt-get install -y --allow-unauthenticated python3 unar git libyaml-dev
RUN pecl install pthreads-3.1.6 yaml-2.0.4 uopz-5.0.2 && docker-php-ext-enable pthreads yaml \
 && echo "zend_extension=$(php-config --extension-dir)/uopz.so" > /usr/local/etc/php/conf.d/uopz.ini \
 && docker-php-ext-install sockets bcmath
RUN git clone https://github.com/iTXTech/Genisys /tmp/g \
 && mkdir -p /opt/core/0.14.3 /opt/core/0.15.10 \
 && git -C /tmp/g archive 0.14.3 | tar x -C /opt/core/0.14.3 \
 && git -C /tmp/g archive c6ef55e | tar x -C /opt/core/0.15.10 && rm -rf /tmp/g
COPY panel.py index.html FreeHost.php /app/
VOLUME /data
EXPOSE 8080 19132-19136/udp
CMD ["python3","-u","/app/panel.py"]
