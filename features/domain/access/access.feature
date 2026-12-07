@domain @adminer_access
Feature: Who may reach Adminer
  In order to keep the database out of reach of everyone but the administrators
  As the operator of a Pimcore installation
  I want the Adminer routes to answer Pimcore admin users only

  # Adminer connects with the credentials of the Pimcore database connection and accepts every login, so the routes
  # themselves decide who may use it: the Studio firewall keeps anonymous requests out, the controller everyone who is
  # not a Pimcore admin. The bundle defines no permission of its own; no Studio permission and no role opens Adminer.

  Scenario: Nobody reaches Adminer without a login
    Then the backend should answer these requests without login with 401:
      | method | path                                                                   |
      | GET    | /pimcore-studio/api/cors-adminer/adminer                               |
      | POST   | /pimcore-studio/api/cors-adminer/adminer                               |
      | GET    | /pimcore-studio/api/cors-adminer/adminer?sql=                          |
      | GET    | /pimcore-studio/api/cors-adminer/adminer/static/functions.js           |
      | GET    | /pimcore-studio/api/cors-adminer/adminer/designs/konya/adminer.css     |

  Scenario Outline: A Studio user who is no admin is refused, whatever permissions he has
    Given there is a Pimcore Studio user "editor" with the permissions "<permissions>"
    And I am logged in to Studio as "editor"
    When I request "<path>" of Adminer
    Then the response should have the status 403
    And the response should say "Adminer is available to Pimcore admin users only."

    Examples:
      | permissions                                                                        | path                       |
      |                                                                                    |                            |
      | objects, documents, assets, users, system_settings, application_logging, translations | ?sql=                   |
      | objects, documents, assets, users, system_settings, application_logging, translations | static/functions.js     |
      | objects, documents, assets, users, system_settings, application_logging, translations | designs/konya/adminer.css |

  Scenario: A role does not open Adminer either
    Given there is a Pimcore Studio role "maintainers" with the permissions "objects, documents, assets, users, system_settings"
    And there is a Pimcore Studio user "maintainer"
    And the Pimcore Studio user "maintainer" has the role "maintainers"
    And I am logged in to Studio as "maintainer"
    When I request "" of Adminer
    Then the response should have the status 403
    And the response should say "Adminer is available to Pimcore admin users only."

  Scenario: An admin gets the files Adminer's pages load
    Given there is a Pimcore Studio user "operator"
    And the Pimcore Studio user "operator" is an administrator
    And I am logged in to Studio as "operator"
    Then Adminer should answer these requests:
      | path                      | status | content type | file                      |
      | static/functions.js       | 200    | text/javascript; charset=UTF-8 | adminer/static/functions.js |
      | designs/konya/adminer.css | 200    | text/css; charset=UTF-8 | designs/konya/adminer.css |
