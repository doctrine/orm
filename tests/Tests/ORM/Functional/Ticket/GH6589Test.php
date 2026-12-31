<?php

declare(strict_types=1);

namespace Doctrine\Tests\ORM\Functional\Ticket;

use Doctrine\Tests\Models\CMS\CmsArticle;
use Doctrine\Tests\Models\CMS\CmsUser;
use Doctrine\Tests\OrmFunctionalTestCase;

class GH6589Test extends OrmFunctionalTestCase
{
    protected function setUp(): void
    {
        $this->useModelSet('cms');

        parent::setUp();
    }

    public function testInitializingPreviousAuthorsArticlesPreservesNewAuthor(): void
    {
        $previous           = new CmsUser();
        $previous->username = $previous->name = 'previous';
        $next               = new CmsUser();
        $next->username     = $next->name = 'next';
        $article            = new CmsArticle();
        $article->topic     = $article->text = 'article';
        $previous->addArticle($article);
        $this->_em->persist($previous);
        $this->_em->persist($next);
        $this->_em->persist($article);
        $this->_em->flush();
        $this->_em->clear();

        $previous = $this->_em->find(CmsUser::class, $previous->id);
        $next     = $this->_em->find(CmsUser::class, $next->id);
        $article  = $this->_em->find(CmsArticle::class, $article->id);

        $next->addArticle($article);
        $previous->articles->removeElement($article);
        self::assertSame($next, $article->user);

        $this->_em->flush();
        $this->_em->clear();

        self::assertSame($next->id, $this->_em->find(CmsArticle::class, $article->id)->user->id);
    }
}
