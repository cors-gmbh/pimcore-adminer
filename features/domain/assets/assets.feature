@domain @adminer_assets
Feature: The files of Adminer's pages
  In order to style and script Adminer without exposing anything else
  As an administrator
  I want the bundle to serve Adminer's static files and its design from the installed package, and nothing else

  # The source version of Adminer runs from vendor/vrana/adminer, which is not below the web root: the bundle answers
  # .../adminer/static/{path} from vrana/adminer/adminer/static and .../adminer/designs/{path} from
  # vrana/adminer/designs, for the file types css, js, svg, ico, png, jpg and gif. The path comes from the URL, so every
  # file has to stay inside its directory: the examples use encoded slashes (%2F), which a browser does not normalize
  # away, and point at files that exist (vrana/adminer/tests/run.js is a JavaScript file of the package outside both
  # directories, index.php the entry point of Adminer).

  Background:
    Given there is a Pimcore Studio user "operator"
    And the Pimcore Studio user "operator" is an administrator
    And I am logged in to Studio as "operator"

  Scenario: The static files and the design are served with their content types
    Then Adminer should answer these requests:
      | path                      | status | content type    | file                        |
      | static/default.css        | 200    | text/css; charset=UTF-8        | adminer/static/default.css  |
      | static/functions.js       | 200    | text/javascript; charset=UTF-8 | adminer/static/functions.js |
      | static/editing.js         | 200    | text/javascript; charset=UTF-8 | adminer/static/editing.js   |
      | static/logo.svg           | 200    | image/svg+xml   | adminer/static/logo.svg     |
      | designs/konya/adminer.css | 200    | text/css; charset=UTF-8        | designs/konya/adminer.css   |

  Scenario: Files of other types are not served, even when they exist
    Then Adminer should answer these requests:
      | path                    | status |
      | static/..%2Findex.php   | 404    |
      | static/..%2Fdesigns.php | 404    |
      | designs/konya/README.md | 404    |

  Scenario: Missing files and directories are not found
    Then Adminer should answer these requests:
      | path                    | status |
      | static/missing.css      | 404    |
      | designs/missing/a.css   | 404    |
      | static/jush             | 404    |
      | designs/konya           | 404    |

  Scenario: A path cannot leave its directory
    Then Adminer should answer these requests:
      | path                                                          | status |
      | static/..%2F..%2Fdesigns%2Fkonya%2Fadminer.css                | 404    |
      | designs/..%2Fadminer%2Fstatic%2Fdefault.css                   | 404    |
      | static/..%2F..%2Ftests%2Frun.js                               | 404    |
      | designs/..%2Ftests%2Frun.js                                   | 404    |
      | static/%2F..%2F..%2F..%2F..%2F..%2F..%2F..%2F..%2Fetc%2Fhosts | 404    |

  Scenario: A path that only passes through a parent directory and comes back is still served
    Then Adminer should answer these requests:
      | path                                         | status | content type | file                       |
      | static/..%2Fstatic%2Fdefault.css             | 200    | text/css; charset=UTF-8 | adminer/static/default.css |
      | designs/konya%2F..%2Fkonya%2Fadminer.css     | 200    | text/css; charset=UTF-8 | designs/konya/adminer.css  |
