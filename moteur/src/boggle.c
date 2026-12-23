#include "boggle.h"

#include <stdio.h>
#include <string.h>

int score_mot(const char *mot)
{
    size_t n = strlen(mot);
    if (n < LONGUEUR_MIN) return 0;
    if (n <= 4) return 1;
    if (n == 5) return 2;
    if (n == 6) return 3;
    if (n == 7) return 5;
    return 11;
}

int score(char *mots[], int nombre)
{
    int total = 0;
    for (int i = 0; i < nombre; i++) {
        total += score_mot(mots[i]);
    }
    return total;
}

int demande_auteur(int argc, char *argv[])
{
    if (argc == 2 && strcmp("author", argv[1]) == 0) {
        printf("Auteur: %s\n", AUTEURS);
        return 1;
    }
    return 0;
}
