@ui_studio @adminer_widget
Feature: Adminer in Pimcore Studio
  In order to look into the database without leaving Studio
  As an administrator
  I want a navigation entry that opens Adminer in a widget, logged in to the Pimcore database

  # The widget is an iframe on the Adminer route of the bundle; the scenarios switch into it and read Adminer's page.

  Scenario: The main navigation leads to Adminer
    Given I am logged in to Pimcore Studio as an administrator
    When I open the main navigation
    Then the "System" navigation entry should contain:
      | Adminer |

  Scenario: Every panel of the bundle opens without errors
    Given I am logged in to Pimcore Studio as an administrator
    Then every registered panel of the group "adminer" should open without errors

  Scenario: The widget shows Adminer logged in to the Pimcore database without asking for credentials
    Given I am logged in to Pimcore Studio as an administrator
    When I open the CoreShop adminer panel
    Then the CoreShop adminer panel should load without errors
    And the CoreShop adminer panel should show Adminer connected to the Pimcore database

  Scenario: Adminer loads its stylesheets and scripts through the bundle and uses the Konya design
    Given I am logged in to Pimcore Studio as an administrator
    When I open the CoreShop adminer panel
    Then the CoreShop adminer panel should load its stylesheets and scripts through the routes of the bundle
    And the CoreShop adminer panel should use the stylesheet "/pimcore-studio/api/cors-adminer/adminer/designs/konya/adminer.css" as its design

  # Suspected bug: the page of every database references syntax highlighting files below static/jush (jush.css and
  # five modules of jush, e.g. static/jush/modules/jush.js). Adminer takes them from a git submodule that the
  # vrana/adminer package does not contain, so the bundle answers each of them with 404 on every page view.
  @wip
  Scenario: Every stylesheet and script Adminer references from the bundle loads
    Given I am logged in to Pimcore Studio as an administrator
    When I open the CoreShop adminer panel
    Then every stylesheet and script of the bundle in the CoreShop adminer panel should load

  Scenario: The Adminer page may be framed and carries Adminer's security headers
    Given I am logged in to Pimcore Studio as an administrator
    When the browser requests "" of Adminer
    Then the answer should have the status 200
    And the answer should have these headers:
      | header                  | value                       |
      | content-type            | text/html; charset=utf-8    |
      | x-frame-options         | (none)                      |
      | content-security-policy | contains: form-action 'self' |
      | x-content-type-options  | nosniff                     |
      | cache-control           | no-cache                    |

  Scenario: A user who is no admin finds Adminer refused in the widget
    Given there is a Pimcore Studio user "editor"
    And I am logged in to Pimcore Studio as "editor"
    When I open the CoreShop adminer panel
    Then the CoreShop adminer panel should show "Adminer is available to Pimcore admin users only."
    And the CoreShop adminer panel should not show Adminer

  # Suspected bug: the frontend registers the navigation entry and the widget for every Studio user
  # (assets/src/modules/adminer-extension.tsx sets no permission and checks no admin flag), so a user who is no admin
  # finds "System > Adminer", and the widget shows the raw JSON answer of the refused request (scenario above).
  @wip
  Scenario: A user who is no admin is not offered Adminer
    Given there is a Pimcore Studio user "editor" with the permissions "objects, documents, assets, users, system_settings"
    And I am logged in to Pimcore Studio as "editor"
    Then the main navigation should not offer Adminer

  Scenario Outline: The browser of a user who is no admin gets nothing from Adminer
    Given there is a Pimcore Studio user "editor" with the permissions "<permissions>"
    And I am logged in to Pimcore Studio as "editor"
    When the browser requests "<path>" of Adminer
    Then the answer should have the status 403

    Examples:
      | permissions                                         | path                      |
      |                                                     |                           |
      | objects, documents, assets, users, system_settings  | ?sql=                     |
      | objects, documents, assets, users, system_settings  | static/functions.js       |
      | objects, documents, assets, users, system_settings  | designs/konya/adminer.css |
