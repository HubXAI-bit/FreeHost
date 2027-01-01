FROM php:7.0-zts
RUN echo 'deb http://archive.debian.org/debian stretch main' > /etc/apt/sources.list \
 && apt-get -o Acquire::Check-Valid-Until=false update \
 && apt-get install -y --allow-unauthenticated python3 unar git libyaml-dev
RUN pecl install pthreads-3.1.6 yaml-2.0.4 uopz-5.0.2 && docker-php-ext-enable pthreads yaml uopz \
 && docker-php-ext-install sockets bcmath
RUN apt-get install -y --allow-unauthenticated cmake zlib1g-dev \
 && git clone https://github.com/pmmp/leveldb /tmp/ldb && cd /tmp/ldb && sed -i 's/VERSION 3\.9/VERSION 3.7/' CMakeLists.txt \
 && cmake -DCMAKE_BUILD_TYPE=Release -DBUILD_SHARED_LIBS=ON -DLEVELDB_BUILD_TESTS=OFF -DLEVELDB_BUILD_BENCHMARKS=OFF -DLEVELDB_SNAPPY=OFF -DLEVELDB_ZSTD=OFF -DLEVELDB_TCMALLOC=OFF . \
 && make -j4 install && ldconfig \
 && git clone https://github.com/pmmp/php-leveldb /tmp/pl && cd /tmp/pl && git checkout -q 9bcae79 \
 && phpize && ./configure --with-leveldb=/usr/local && make install && docker-php-ext-enable leveldb && rm -rf /tmp/ldb /tmp/pl
RUN git clone https://github.com/iTXTech/Genisys /tmp/g \
 && mkdir -p /opt/core/0.14.3 /opt/core/0.15.10 \
 && git -C /tmp/g archive 0.14.3 | tar x -C /opt/core/0.14.3 \
 && git -C /tmp/g archive c6ef55e | tar x -C /opt/core/0.15.10 && rm -rf /tmp/g
RUN a=$(uname -m | sed s/x86_64/amd64/); u=https://github.com/playit-cloud/playit-agent/releases/download; curl -sfL -o /usr/local/bin/playit-claim $u/v0.15.26/playit-linux-$a && curl -sfL -o /usr/local/bin/playit $u/v2.1.1/playit-linux-$a && chmod +x /usr/local/bin/playit /usr/local/bin/playit-claim
RUN sed -i 's/packetLimit = 1000;/packetLimit = 20000;/' /opt/core/*/src/raklib/server/SessionManager.php
ENV LANG=C.UTF-8
COPY CoordDay.php tunnel.py panel.py index.html FreeHost.php /app/
VOLUME /data
EXPOSE 8080 8081 19132-19136/udp
CMD ["python3","-u","/app/panel.py"]
