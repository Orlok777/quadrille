# Étape 1 : moteur de jeu en C (module L1) et son dictionnaire binaire.
# La liste de mots française vient du paquet Debian wfrench (/usr/share/dict/french) ;
# dictionnary_build la normalise (accents retirés, mots avec tiret ou apostrophe écartés).
FROM debian:bookworm-slim AS moteur
RUN apt-get update \
    && apt-get install -y --no-install-recommends gcc libc6-dev make wfrench \
    && rm -rf /var/lib/apt/lists/*
COPY moteur /moteur
RUN make -C /moteur clean all \
    && /moteur/bin/dictionnary_build /usr/share/dict/french /moteur/data/fr.lex

# Étape 2 : dictionnaire des définitions en Java (module L1 bis), jar unique avec ses dépendances.
FROM maven:3.9-eclipse-temurin-17 AS jdict
COPY jdict /jdict
RUN mvn -q -f /jdict/pom.xml -DskipTests package

# Étape 3 : bibliothèques PHP (PHPMailer, utilisé en local ; en ligne, l'API d'envoi le remplace).
FROM composer:2 AS vendor
COPY composer.json /app/
RUN composer install -d /app --no-dev --no-interaction --no-progress --ignore-platform-reqs

# Étape 4 : site PHP. Seuls les exécutables et les données sont repris, pas les compilateurs.
FROM php:8.2-apache

# Sans réglage de langue, les accents renvoyés par Java deviennent des « ? ».
ENV LANG=C.UTF-8

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev libpng-dev libjpeg62-turbo-dev libwebp-dev \
       default-jre-headless \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install pdo_pgsql gd \
    && rm -rf /var/lib/apt/lists/*

# Seul public/ est servi : le moteur, le dictionnaire et le code ne sont pas téléchargeables.
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

# Port attendu par Render, version d'Apache masquée, envoi de fichiers limité à 2 Mo (avatars).
RUN sed -i 's/^Listen 80$/Listen 10000/' /etc/apache2/ports.conf \
    && sed -i 's/:80>/:10000>/' /etc/apache2/sites-available/000-default.conf \
    && printf 'ServerTokens Prod\nServerSignature Off\n' > /etc/apache2/conf-enabled/zz-securite.conf \
    && printf 'upload_max_filesize = 2M\npost_max_size = 3M\nexpose_php = Off\ndisplay_errors = Off\n' > /usr/local/etc/php/conf.d/zz-quadrille.ini

COPY . /var/www/html/
COPY --from=moteur /moteur/bin /var/www/html/moteur/bin
COPY --from=moteur /moteur/data/fr.lex /var/www/html/moteur/data/fr.lex
COPY --from=jdict /jdict/target/jdict.jar /var/www/html/jdict/jdict.jar
COPY --from=vendor /app/vendor /var/www/html/vendor
RUN chown -R www-data:www-data /var/www/html/data

# Emplacements lus par le site (voir src/bootstrap.php). Les définitions, produites à partir du
# dump du Wiktionnaire (voir jdict/README.md), sont facultatives : sans elles, la page est désactivée.
ENV DICO_LEX=/var/www/html/moteur/data/fr.lex \
    JDICT_JAR=/var/www/html/jdict/jdict.jar \
    JDICT_DEFINITIONS=/var/www/html/data/definitions

EXPOSE 10000
