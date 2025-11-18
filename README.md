# Cockpit Project

## Introduction

This is a story of the cockpit project.
Not only is this a coding project, but an attempt at wrapping my life around a framework.
This will hopefully include all major aspects that life is composed of, such as planning, finances, etc.

I intend for this readme file to be a journal for the creation of this project, rather than a regular documentation.

## Initialization

I decided I will be using **DDEV** and **Symfony** for this project, as I'm already somewhat familiar with them.

So I begin...

Just as the [DDEV documentation for Symfony](https://docs.ddev.com/en/stable/users/quickstart/#symfony) quickstart describes

```
mkdir cockpit
cd cockpit
ddev config --project-type=symfony --docroot=public
ddev composer create-project symfony/skeleton
ddev composer require webapp
```
```
Do you want to include Docker configuration from recipes?
[x] No permanently, never ask again for this project
```

Next, obviously let's make it a git repository

```
git init
git remote add origin https://github.com/Killcodev/cockpit.git
git add .
git commit -m "Initial commit, Symfony project structure and README"
git push
```

There we go, the project has been initialized.
Let's start developing.

## Entities

I decided to begin with creating **User**

`ddev console make:user`

Boom! User exists.
Now for some entities. One of the basic functionalities of the project will be task management. I intend the app to have a built in **Kanban Board System**. Related objects are:
**Board**, **Column**, **Task**.

```
ddev console make:entity Board
ddev console make:entity Column
ddev console make:entity Task
```

```
ddev console make:migration
ddev console doctrine:migrations:migrate
```

Entities have the following structure:

### 🧑‍💼User
| Field    | Type         | Constraints                 |
| -------- | ------------ | --------------------------- |
| id       | INT          | AUTO_INCREMENT, PRIMARY KEY |
| email    | VARCHAR(180) | NOT NULL, UNIQUE            |
| roles    | JSON         | NOT NULL                    |
| password | VARCHAR(255) | NOT NULL                    |
| username | VARCHAR(50)  | NOT NULL                    |

### 🗂️Board
| Field       | Type         | Constraints                       |
| ----------- | ------------ | --------------------------------- |
| id          | INT          | AUTO_INCREMENT, PRIMARY KEY       |
| owner_id    | INT          | NOT NULL, FOREIGN KEY → `user.id` |
| name        | VARCHAR(120) | NOT NULL                          |
| description | LONGTEXT     | DEFAULT NULL                      |

### 📊Column
| Field    | Type        | Constraints                        |
| -------- | ----------- | ---------------------------------- |
| id       | INT         | AUTO_INCREMENT, PRIMARY KEY        |
| board_id | INT         | NOT NULL, FOREIGN KEY → `board.id` |
| name     | VARCHAR(80) | NOT NULL                           |
| position | SMALLINT    | NOT NULL                           |

### ✅Task
| Field            | Type         | Constraints                             |
| ---------------- | ------------ | --------------------------------------- |
| id               | INT          | AUTO_INCREMENT, PRIMARY KEY             |
| user_id          | INT          | DEFAULT NULL, FOREIGN KEY → `user.id`   |
| board_id         | INT          | DEFAULT NULL, FOREIGN KEY → `board.id`  |
| board_column_id  | INT          | DEFAULT NULL, FOREIGN KEY → `column.id` |
| title            | VARCHAR(160) | NOT NULL                                |
| description      | LONGTEXT     | DEFAULT NULL                            |
| priority         | SMALLINT     | NOT NULL                                |
| due_at           | DATETIME     | DEFAULT NULL                            |
| labels           | JSON         | DEFAULT NULL                            |
| estimate_minutes | INT          | DEFAULT NULL                            |
| created_at       | DATETIME     | NOT NULL                                |
| updated_at       | DATETIME     | NOT NULL                                |
| position         | INT          | NOT NULL                                |

## PHPMYADMIN

I decide to add **phpMyAdmin** for convenience.

`ddev get ddev/ddev-phpmyadmin`

```
.ddev/docker-compose.phpmyadmin.yaml
...
    ports:
      - "8081:80"
```

## User addition

For now our database stays empty. We need to be able to add User to even start working on the app, later we will focus on seeding the database with boards, columns and tasks, but User addition is essential

`ddev console make:command app:create-user`

This creates `src/Command/CreateUserCommand.php`, we modify it and now we're able to add our first **User** by using a command

```
php bin/console app:create-user "email" "username" "password"

Output:
[OK] User created: email=mapinjo@gmail.com, username=Maciek, roles=ROLE_USER
```

Success! We now have our first user!


## Creating the first page

With some basic entities ready, it's time to create the basis for the application.
I will first create the welcome page and the task page, each will be represented by
it's corresponding controller and twig file.

There will be persisting header, and a sidebar for navigation, rendered inside the `base.html.twig`.

The following files were added:

```
src/Controller/Dashboard
src/
  Controller/
    DashboardController.php
    TaskController.php

templates/
  base.html.twig
  _partials/
    header.html.twig
    sidebar.html.twig
  dashboard/
    index.html.twig
  task/
    index.html.twig

assets/
  styles/
    layout.css
```