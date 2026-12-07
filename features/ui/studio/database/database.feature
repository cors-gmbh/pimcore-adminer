@ui_studio @adminer_database
Feature: Working with the Pimcore database in Adminer
  In order to inspect and query the data of Pimcore
  As an administrator
  I want Adminer in Studio to work on the Pimcore database: browse tables, select data and run SQL commands

  # Adminer only ever works on tables the scenario creates in the database of the test app (prefix "behat_adminer_",
  # dropped after every scenario). The scenarios' hook makes Pimcore's cache list only that database for Adminer
  # (PimcoreAdminerPlugin::databases() reads the cache first): the test runs share their MySQL server with others.

  Background:
    Given the Pimcore database has a table "behat_adminer_notes" with the rows:
      | title  | body               |
      | First  | Adminer in Studio  |
      | Second | Shared PHP session |
    And I am logged in to Pimcore Studio as an administrator

  Scenario: Adminer offers the databases Pimcore's cache lists for it
    Given Pimcore's cache lists the databases "the Pimcore database, behat_adminer_archive" for Adminer
    When I open the CoreShop adminer panel
    Then the CoreShop adminer panel should show Adminer connected to the Pimcore database
    And the CoreShop adminer panel should offer the databases "the Pimcore database, behat_adminer_archive"

  Scenario: Adminer lists the tables of the Pimcore database and selects their data
    When I open the CoreShop adminer panel
    Then the CoreShop adminer panel should list the table "behat_adminer_notes"
    And the CoreShop adminer panel should list the table "users"
    When I select the data of the table "behat_adminer_notes" in the CoreShop adminer panel
    Then the CoreShop adminer panel should show the rows:
      | id | title  | body               |
      | 1  | First  | Adminer in Studio  |
      | 2  | Second | Shared PHP session |

  Scenario: SQL commands can be executed one after the other
    When I open the CoreShop adminer panel
    And I execute the SQL command "SELECT title FROM behat_adminer_notes ORDER BY id" in the CoreShop adminer panel
    Then the CoreShop adminer panel should show the result:
      | title  |
      | First  |
      | Second |
    When I execute the SQL command "SELECT body FROM behat_adminer_notes WHERE id = 2" in the CoreShop adminer panel
    Then the CoreShop adminer panel should show the result:
      | body               |
      | Shared PHP session |
    When I execute the SQL command "UPDATE behat_adminer_notes SET title = 'Changed' WHERE id = 1" in the CoreShop adminer panel
    And I execute the SQL command "SELECT title FROM behat_adminer_notes WHERE id = 1" in the CoreShop adminer panel
    Then the CoreShop adminer panel should show the result:
      | title   |
      | Changed |

  Scenario: The SQL command suggests the tables and their columns
    When I open the CoreShop adminer panel
    Then the SQL command of the CoreShop adminer panel should suggest the table "behat_adminer_notes"
    And the SQL command of the CoreShop adminer panel should suggest for the table "behat_adminer_notes" exactly the columns "id, title, body"
